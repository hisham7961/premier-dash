<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillResult;
use App\Jobs\Workforce\CarryARun;
use App\Models\ReportExport;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The addresses of runs, answers, results, files and kinds of work. */
final class WorkOverTheWireTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_ASSIGN, P::REPORTS_EXPORT, P::DASHBOARD_VIEW]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);
    }

    #[Test]
    public function work_is_given_asks_for_what_is_missing_is_answered_and_read_as_a_result(): void
    {
        $this->skillsDo(['cash_forecast' => fn ($acting, array $input): SkillResult => self::found((string) $input['days'], 'cash_after')], ['cash_forecast' => ['input' => [
            'type' => 'object', 'required' => ['days', 'basis'], 'properties' => ['days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365], 'basis' => ['type' => 'string', 'enum' => ['confirmed', 'expected']]],
        ]]]);
        $layla = $this->employ($this->oursOffice, ['skills' => [['key' => 'cash_forecast', 'version' => 1]], 'permissions' => [P::DASHBOARD_VIEW]]);

        $offered = $this->as($this->insider)->getJson($this->at('methods?to=d'.$layla->id))->assertOk()->json('data');
        self::assertNotSame([], $offered);
        self::assertSame(['d'.$layla->id], array_column($offered[0]['who'], 'id'));
        self::assertTrue($offered[0]['is_ready']);
        self::assertSame(['days', 'basis'], array_column($offered[0]['fields'], 'name'));

        $order = $this->postJson($this->at('orders'), ['title' => 'Cash to come', 'purpose' => 'To plan payments', 'to' => 'd'.$layla->id, 'expects' => ['result' => 'What is left'], 'input' => ['method' => $offered[0]['key']]])->assertCreated()->json('data');
        Queue::assertPushedOn('workforce', CarryARun::class);
        $this->aWorkerComes();

        $asked = $this->getJson($this->at("orders/{$order['id']}/runs"))->assertOk();
        $asked->assertJsonPath('data.0.outcome', 'needs_answer')->assertJsonPath('data.0.why.key', 'say_first')->assertJsonPath('meta.may', ['answer']);
        self::assertSame([['days', 'number'], ['basis', 'choice']], array_map(static fn (array $one): array => [$one['name'], $one['type']], $asked->json('meta.asks.fields')));
        $seen = $asked->json('meta.seen');

        $this->postJson($this->at("orders/{$order['id']}/details"), ['seen' => $seen, 'answers' => ['days' => 'soon', 'basis' => 'confirmed', 'extra' => 'x']])
            ->assertUnprocessable()->assertJsonPath('problems', ['answers_do_not_fit'])->assertJsonPath('fields', ['extra', 'days']);
        $this->postJson($this->at("orders/{$order['id']}/details"), ['seen' => $seen - 1, 'answers' => ['days' => 30, 'basis' => 'confirmed']])->assertStatus(409);
        $this->postJson($this->at("orders/{$order['id']}/details"), ['seen' => $seen, 'answers' => ['days' => 30, 'basis' => 'confirmed']])->assertOk();
        $this->postJson($this->at("orders/{$order['id']}/details"), ['seen' => $seen, 'answers' => ['days' => 30]])->assertStatus(409);
        $this->aWorkerComes();

        self::assertSame([['days' => 30, 'basis' => 'confirmed']], array_column($this->skillsHere->asked, 'input'));
        $run = $this->getJson($this->at("orders/{$order['id']}/runs"))->json('data.0');
        self::assertSame([2, 'completed'], [$run['number'], $run['outcome']]);
        self::assertNull($run['cost'], 'What it cost asks for a right of its own.');
        $steps = $this->getJson($this->at("orders/{$order['id']}/runs/{$run['id']}"))->assertOk()->json('data.steps');
        self::assertSame(['figures' => 1, 'tables' => 0, 'findings' => 0, 'sources' => 1, 'unknown' => 0], collect($steps)->firstWhere('kind', 'skill')['gave']);

        $line = $this->getJson($this->at('results'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.withheld', 0)->json('data.0');
        self::assertSame([true, 'Cash to come'], [$line['is_final'], $line['title']]);
        // A check is told by the name the piece that made it gave it, and by none where it gave none.
        Lang::addLines(['workforce_quality.checks.invented.name' => 'Holds together'], 'en');
        $this->getJson($this->at('results/'.$line['id']))->assertJsonPath('data.checks.0', ['key' => 'invented', 'name' => 'Holds together', 'name_ar' => null, 'passed' => true, 'why' => null])->assertJsonPath('data.figures.0.said', null);
        $this->getJson($this->at('results/'.$line['id']))->assertOk()->assertJsonPath('data.figures.0.value', '30')->assertJsonPath('data.may', ['file'])->assertJsonPath('data.asked.method.key', $offered[0]['key']);
        $this->getJson($this->at('results?order='.$order['id'].'&words=cash&state=passed'))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->at('results?state=elsewhere'))->assertUnprocessable();
    }

    #[Test]
    public function of_work_about_a_record_closed_to_the_reader_the_runs_tell_that_it_runs_and_nothing_of_what_about(): void
    {
        $this->skillsDo(['sales' => self::found()], ['sales' => ['names' => ['en' => 'About Mr Hidden', 'ar' => 'عن السيد Hidden']]]);
        $order = $this->queued($this->oursOffice);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
        $run = $this->lastRun($order);
        $at = ["orders/{$order->id}/runs", "orders/{$order->id}/runs/{$run->id}", "orders/{$order->id}"];
        self::assertStringContainsString('Hidden', $this->as($this->insider)->getJson($this->at($at[1]))->assertOk()->getContent());

        DB::table('tasks')->where('id', $order->task_id)->update(['kind' => Task::AUDIT_REMEDIATION, 'title' => 'Ask Mr Hidden']);

        foreach ($at as $one) {
            self::assertStringNotContainsString('Hidden', $this->as($this->insider)->getJson($this->at($one))->assertOk()->getContent(), $one);
        }

        $told = $this->getJson($this->at($at[1]))->json('data');
        self::assertSame([$run->state, null, null, count($run->steps)], [$told['state'], $told['method'], $told['steps'][1]['skill'], count($told['steps'])]);
        self::assertStringContainsString('Hidden', $this->as($this->owner)->getJson($this->at($at[1]))->assertOk()->getContent());
    }

    #[Test]
    public function to_lead_an_employee_and_answer_for_it_opens_nothing_the_account_of_that_person_does_not(): void
    {
        $this->skillsDo(['sales' => self::found(restsOn: [P::FINANCE_VIEW])]);
        $who = $this->employ($this->oursOffice);
        $leads = $this->userWith([P::WORKFORCE_VIEW, P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $this->pastTheDoors(static fn () => $who->forceFill(['manager_user_id' => $leads->id, 'responsible_user_id' => $leads->id])->save());
        $order = $this->queued($this->oursOffice, for: $who);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
        $made = $this->results($order)->sole();

        // No figure without the right to it, no work given without that right, and nothing of an office next door.
        $this->as($leads)->getJson($this->at('results'))->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.withheld', 1);
        $this->getJson($this->at('results/'.$made->id))->assertNotFound();
        $this->postJson($this->at('orders'), ['to' => 'employee:'.$who->id, 'title' => 'One more', 'result' => 'A figure'])->assertForbidden();
        $this->getJson("/api/v1/workforce/offices/{$this->twoBooksOffice->id}/results")->assertNotFound();

        // The right alone changes the first of them, with nobody touching who leads whom.
        $leads->permissionOverrides()->syncWithoutDetaching([DB::table('permissions')->where('key', P::FINANCE_VIEW)->value('id') => ['granted' => true]]);
        $this->app->forgetScopedInstances();
        $this->as(User::query()->findOrFail($leads->id))->getJson($this->at('results/'.$made->id))->assertOk();
    }

    #[Test]
    public function a_result_is_open_only_to_whoever_holds_what_it_rests_on_and_so_is_its_file(): void
    {
        $this->skillsDo(['sales' => self::found(restsOn: [P::FINANCE_VIEW])]);
        $order = $this->queued($this->oursOffice);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $made = $this->results($order)->sole();

        $this->as($this->insider)->getJson($this->at('results'))->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('meta.withheld', 1);
        $this->getJson($this->at('results/'.$made->id))->assertNotFound();
        $this->postJson($this->at("results/{$made->id}/files"), ['format' => 'csv'])->assertNotFound();
        $this->getJson($this->at("orders/{$order->id}/runs/{$this->lastRun($order)->id}"))->assertOk()->assertJsonPath('data.steps.1.is_closed_to_you', true)->assertJsonPath('data.steps.1.gave', null);

        $file = $this->as($this->owner)->postJson($this->at("results/{$made->id}/files"), ['format' => 'csv'])->assertCreated()->json('data');
        self::assertSame('completed', $file['status']);
        $kept = $this->get($file['download_url'])->assertOk()->streamedContent();
        self::assertStringContainsString('120.500', $kept);
        self::assertSame([P::FINANCE_VIEW], ReportExport::query()->sole()->filters['relies_on']);
        $this->postJson($this->at("results/{$made->id}/files"), ['format' => 'csv', 'table' => 'sales.nothing'])->assertNotFound();
        $this->postJson($this->at("results/{$made->id}/files"), ['format' => 'docx'])->assertUnprocessable();
    }

    #[Test]
    public function the_file_of_a_result_of_a_group_is_handed_out_while_its_reader_holds_what_the_group_asks(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->groupOffice);
        $this->work();
        $made = $this->results($order)->sole();
        $address = $this->as($this->insider)->postJson($this->at("results/{$made->id}/files", $this->groupOffice), ['format' => 'csv'])->assertCreated()->json('data.download_url');
        $this->get($address)->assertOk();

        foreach ([P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED] as $right) {
            $id = DB::table('permissions')->where('key', $right)->value('id');
            $this->insider->permissionOverrides()->syncWithoutDetaching([$id => ['granted' => false]]);
            $this->as($this->insider->fresh())->get($address)->assertForbidden();
            $this->insider->permissionOverrides()->syncWithoutDetaching([$id => ['granted' => true]]);
        }
    }

    #[Test]
    public function each_question_is_answered_in_its_turn_and_none_of_them_uses_up_an_attempt(): void
    {
        $number = ['type' => 'integer'];
        $this->skillsDo(['sales' => static function (ActingFor $acting, array $input): SkillResult {
            $missing = array_find(['one', 'two', 'three', 'four'], static fn (string $name): bool => ! isset($input[$name]));

            return $missing === null ? self::found() : new SkillResult(SkillResult::NEEDS_INPUT, 'say_first', unknown: ['input:'.$missing]);
        }], ['sales' => ['input' => ['type' => 'object', 'properties' => ['one' => $number, 'two' => $number, 'three' => $number, 'four' => $number]]]]);
        $order = $this->queued($this->oursOffice);
        $this->work();

        foreach (['one', 'two', 'three', 'four'] as $name) {
            self::assertSame([Stage::NeedsAnswer, 1], [$this->stageOf($order), $order->attempts]);
            $this->travel(1)->minutes();
            $seen = $this->as($this->owner)->getJson($this->at("orders/{$order->id}/runs"))->json('meta.seen');
            $this->postJson($this->at("orders/{$order->id}/details"), ['seen' => $seen, 'answers' => [$name => 5]])->assertOk();
            $this->work();
        }

        self::assertSame([Stage::Completed, 1], [$this->stageOf($order), $order->attempts], (string) $order->stage_reason);
    }

    #[Test]
    public function the_last_answer_is_the_one_that_is_used(): void
    {
        $this->skillsDo(['sales' => static fn (ActingFor $acting, array $input): SkillResult => ($input['days'] ?? 0) >= 10 ? self::found()
            : new SkillResult(SkillResult::NEEDS_INPUT, isset($input['days']) ? 'input_does_not_fit' : 'say_first', unknown: ['input:days'])], ['sales' => ['input' => ['type' => 'object', 'properties' => ['days' => ['type' => 'integer', 'minimum' => 10]], 'required' => ['days']]]]);
        $order = $this->queued($this->oursOffice);
        $this->work();

        foreach (['5', '30'] as $answer) {
            $this->travel(1)->minutes();
            $this->pastTheDoors(fn () => self::assertSame([], $this->boardOf()->answer($order->refresh(), ActingFor::person($this->insider, $this->oursOffice), $answer)));
            $this->work();
        }

        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        self::assertSame([['days' => 5], ['days' => 30]], array_column($this->skillsHere->asked, 'input'));
    }

    #[Test]
    public function the_days_of_the_list_are_those_of_the_office(): void
    {
        $this->travelTo('2027-07-04 22:30:00'); // 5 July, half past one in the night in Kuwait
        $this->skillsDo(['sales' => self::found()]);
        $this->queued($this->oursOffice);
        $this->work();

        foreach (['2027-07-04' => 0, '2027-07-05' => 1] as $day => $many) {
            $this->as($this->insider)->getJson($this->at("results?from={$day}&to={$day}"))->assertOk()->assertJsonPath('meta.total', $many);
        }
    }

    #[Test]
    public function another_office_and_whoever_may_not_answer_get_nothing(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $theirs = $this->queued($this->theirsOffice, order: ['on_behalf_of' => $this->stranger->id, 'asked_by_user_id' => $this->stranger->id]);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
        $made = $this->results($theirs)->sole();
        $this->as($this->insider);

        foreach (['results/'.$made->id, "orders/{$theirs->id}/runs", "orders/{$theirs->id}/runs/{$this->lastRun($theirs)->id}"] as $path) {
            $this->getJson($this->at($path))->assertNotFound();
            $this->getJson($this->at($path, $this->theirsOffice))->assertNotFound();
        }

        $ours = $this->queued($this->oursOffice);
        $this->postJson($this->at("orders/{$ours->id}/details"), ['seen' => $ours->lock_version, 'answers' => ['x' => 1]])->assertUnprocessable()->assertJsonPath('problems.0', 'this_cannot_happen_now');
        $this->as($this->adviser)->getJson($this->at('results'))->assertStatus(403);
    }

    private function as(User $person): self
    {
        $this->actingAs($person, 'sanctum');

        return $this;
    }

    private function at(string $path, ?WorkforceOffice $office = null): string
    {
        return '/api/v1/workforce/offices/'.($office ?? $this->oursOffice)->id.'/'.$path;
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }
}
