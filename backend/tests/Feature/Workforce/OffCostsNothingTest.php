<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tower\RestsOn;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What the center costs whoever does not use it, counted in questions to the database, which no busy machine changes. */
final class OffCostsNothingTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    /** Pages of the business and the law that show tasks and requests, or say how many of them wait. */
    private const array ASKED = ['/api/v1/auth/me', '/api/v1/legal/inbox', '/api/v1/legal/tasks', '/api/v1/legal/approvals', '/api/v1/search?q=margin', '/api/v1/dashboard'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::DASHBOARD_VIEW, P::FINANCE_VIEW, P::LEGAL_VIEW, P::WORKFORCE_ASSIGN, P::WORKFORCE_GOVERN, P::WORKFORCE_VIEW_AUDIT]);
    }

    #[Test]
    public function where_nobody_ever_turned_it_on_no_page_asks_for_anything_of_it(): void
    {
        AppSetting::query()->where('key', 'workforce.center')->delete();
        Cache::flush();

        foreach (self::ASKED as $address) {
            self::assertSame([], $this->ofTheCenter($address), $address);
        }
    }

    #[Test]
    public function turned_off_again_only_the_notices_ask_whose_offices_are_open(): void
    {
        $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'in_review']);
        $this->order($this->groupOffice, $this->employ($this->groupOffice), ['stage' => 'queued']);
        self::assertNotSame([], $this->ofTheCenter('/api/v1/auth/me'), 'on, it is asked who may open what');
        $this->turnTheWorkforce(false);

        // What an office told somebody while it was on is read while it is off, by whoever it is open to.
        foreach (self::ASKED as $address) {
            self::assertSame($address === '/api/v1/legal/inbox' ? ['workforce_offices', 'workforce_office_members'] : [], $this->ofTheCenter($address), $address);
        }
    }

    #[Test]
    public function with_the_center_on_a_page_asks_no_more_the_more_offices_and_employees_there_are(): void
    {
        // More finds than a search shows of a kind, and work in two offices: from there on only the numbers grow.
        for ($n = 0; $n < 12; $n++) {
            $this->order([$this->oursOffice, $this->twoBooksOffice][$n % 2], $this->employ([$this->oursOffice, $this->twoBooksOffice][$n % 2]), ['stage' => 'in_review']);
        }

        $few = $this->asksEach();

        foreach ([$this->twoBooksOffice, $this->ownBooksOffice, $this->plannedOffice, $this->oursOffice, $this->oursOffice, $this->groupOffice] as $n => $office) {
            for ($more = 0; $more < 3; $more++) {
                $this->order($office, $this->employ($office, as: ['name_en' => "Nora {$n} {$more}"]), ['stage' => ['in_review', 'queued', 'waiting'][$more]]);
            }
        }

        self::assertSame($few, $this->asksEach());
    }

    #[Test]
    public function a_list_of_finished_tasks_names_whoever_finished_them_with_one_question_for_all(): void
    {
        $asked = fn (): int => count($this->statements('/api/v1/legal/tasks?state=done'));
        $this->finished($this->ours, 2);
        $two = $asked();
        $this->finished($this->ours, 6);
        self::assertSame($two, $asked());
        $names = array_column(array_column($this->actingAs($this->owner)->getJson('/api/v1/legal/tasks?state=done')->assertOk()->json('data'), 'who_finished_it'), 'name');
        self::assertSame(array_fill(0, 8, $this->insider->name), $names);
    }

    #[Test]
    public function what_is_kept_about_the_books_is_not_worked_out_again_because_an_employee_works(): void
    {
        $rests = function (): string {
            $this->app->forgetScopedInstances();
            $reader = $this->owner->fresh();
            app(CompanyContext::class)->resolve($reader, $reader->companies->map(static fn (Company $one): int => (int) $one->id)->all());
            app(LegalEntityContext::class)->resolveAll($reader);

            return app(RestsOn::class)->behind(EntityBooks::verifiedCompanies($this->ours), $reader, entityIds: [(int) $this->ours->id]);
        };
        $task = $this->boardTask();
        $order = $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'queued']);
        $was = $rests();

        DB::table('workforce_orders')->where('id', $order->id)->update(['stage' => 'running']);
        DB::table('tasks')->where('id', $order->task_id)->update(['state' => Task::IN_PROGRESS, 'updated_at' => now()]);
        $this->order($this->oursOffice, $this->employ($this->oursOffice, as: ['name_en' => 'Nora']), ['stage' => 'queued']);
        $asked = DB::table('approvals')->insertGetId([
            'operation' => 'workforce.result.release', 'status' => 'pending', 'payload' => '{}', 'payload_digest' => str_repeat('0', 64), 'scope_kind' => Approval::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id,
        ]);
        DB::table('approval_events')->insert(['approval_id' => $asked, 'action' => 'requested']);
        self::assertSame($was, $rests());

        DB::table('tasks')->where('id', $task->id)->update(['title' => 'Another']);
        self::assertNotSame($was, $rests(), 'work of a person still counts');
    }

    private function boardTask(): Task
    {
        return Task::query()->create(['kind' => Task::GENERAL, 'title' => 'Invented', 'state' => Task::OPEN, 'origin' => Task::BY_A_PERSON, 'created_by' => $this->owner->id, 'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id]);
    }

    private function finished(LegalEntity $company, int $many): void
    {
        for ($n = 0; $n < $many; $n++) {
            Task::query()->create([
                'kind' => Task::GENERAL, 'title' => 'Invented '.$n, 'state' => Task::DONE, 'completed_at' => now(), 'completed_by' => $this->insider->id, 'origin' => Task::BY_A_PERSON,
                'created_by' => $this->owner->id, 'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $company->id,
            ]);
        }
    }

    /** @return array<string, int> */
    private function asksEach(): array
    {
        return array_combine(self::ASKED, array_map(fn (string $address): int => count($this->statements($address)), self::ASKED));
    }

    /** @return list<string> the tables of the center that are read to answer it */
    private function ofTheCenter(string $address): array
    {
        // A question about tasks may name one of these tables in a condition. What is counted is a question more.
        $met = array_map(static fn (string $one): ?string => preg_match('/^\(?select .*? from "?(\w+)/', $one, $its) === 1 ? $its[1] : null, $this->statements($address));

        return array_values(array_unique(array_filter($met, static fn (?string $table): bool => str_starts_with((string) $table, 'workforce_'))));
    }

    /** @return list<string> what the second reader asks: what is kept for some minutes is kept */
    private function statements(string $address): array
    {
        $this->actingAs($this->owner)->getJson($address)->assertOk();
        $this->app->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->getJson($address)->assertOk();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }
}
