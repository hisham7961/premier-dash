<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Governance;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Models\AiProvider;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

final class PausesAndStopsTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;
    use WorkInAnOffice;

    private User $guard;

    private User $governor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWork();
        $this->testsSay(true);
        $this->guard = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STOP], [$this->books['ours']->id]);
        $this->governor = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_GOVERN], [$this->books['ours']->id]);
    }

    #[Test]
    public function a_stop_says_before_what_it_would_do_and_changes_nothing_by_that(): void
    {
        $one = $this->employ($this->oursOffice);
        $this->order($this->oursOffice, $one, ['stage' => 'running']);
        $this->order($this->oursOffice, $one, ['stage' => 'queued']);
        $this->order($this->oursOffice, $one, ['stage' => 'completed']);
        $this->order($this->theirsOffice, $this->employ($this->theirsOffice), ['stage' => 'running'], $this->stranger);

        $told = $this->asks($this->guard, 'GET', 'emergency/foreseen?scope=office')->assertOk()->json('data');
        $this->assertSame([true, ['running' => 1, 'waiting' => 1, 'employees' => 1, 'offices' => 1], []], [$told['may'], $told['work'], $told['warnings']]);
        $this->assertContains('the_step_that_runs', array_column($told['cannot'], 'key'));
        $this->assertSame(0, WorkforceHold::query()->whateverTheOffice()->count());
        $this->asks($this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]), 'GET', 'emergency/foreseen?scope=office')->assertForbidden();
    }

    #[Test]
    public function what_can_be_put_to_rest_is_offered_by_name_to_whoever_may_do_it(): void
    {
        $one = $this->employ($this->oursOffice);
        $open = $this->order($this->oursOffice, $one, ['stage' => 'running']);
        $this->order($this->oursOffice, $one, ['stage' => 'completed']);
        $this->order($this->theirsOffice, $this->employ($this->theirsOffice), ['stage' => 'running'], $this->stranger);

        $told = $this->asks($this->guard, 'GET', 'emergency/targets')->assertOk()->json('data');
        $this->assertSame([[(int) $one->id], [(int) $open->id], ['running']], [array_column($told['employees'], 'id'), array_column($told['runs'], 'id'), array_column($told['runs'], 'stage')]);
        $appoints = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], [$this->books['ours']->id]);
        $this->assertSame([1, [], []], [count(($theirs = $this->asks($appoints, 'GET', 'emergency/targets')->assertOk()->json('data'))['employees']), $theirs['departments'], $theirs['runs']]);
        $this->asks($this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]), 'GET', 'emergency/targets')->assertForbidden();

        // Whoever only governs is not offered the pause of an office, which its own desk would refuse them.
        $this->assertNotContains('office', $this->asks($this->governor, 'GET', 'emergency')->assertOk()->json('data.may'));
        $this->asks($this->governor, 'POST', 'emergency', ['scope' => 'office', 'why' => 'Invented'])->assertForbidden();
    }

    #[Test]
    public function what_a_stop_cannot_call_back_is_told_in_money_to_whoever_may_see_costs(): void
    {
        $this->priced = $this->pricedModel('invented');
        $this->budget($this->oursOffice, '100');
        $this->order($this->oursOffice, $one = $this->employ($this->oursOffice), ['stage' => 'running']);
        $order = $this->order($this->oursOffice, $one, ['stage' => 'running']);
        $acting = $this->employeeFor($this->oursOffice, $one, $order);
        // A million tokens at a dollar the million are held for a call under way.
        $this->atWork($acting, fn () => $this->held($acting));

        $payer = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STOP, P::WORKFORCE_VIEW_COSTS], [$this->books['ours']->id]);
        $this->assertSame(['amount' => '1.000000', 'currency' => 'USD'], $this->asks($payer, 'GET', 'emergency/foreseen?scope=office')->assertOk()->json('data.in_flight'));
        $this->assertNull($this->asks($this->guard, 'GET', 'emergency/foreseen?scope=office')->assertOk()->json('data.in_flight'));

        $this->runs = true;
        $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'The figures are wrong'])->assertCreated()->assertJsonPath('data.in_flight', null);
        $this->asks($payer, 'GET', 'emergency')->assertOk()->assertJsonPath('data.standing.0.in_flight.amount', '1.000000');
    }

    #[Test]
    public function a_stop_is_asked_first_and_confirmed_when_the_last_work_has_come_to_rest(): void
    {
        $order = $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'running']);
        $this->runs = true;
        $hold = $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'The figures are wrong'])->assertCreated()->json('data');

        $this->assertSame(['stopping', 1, 1, 'stop'], [$hold['state'], $hold['ran'], $hold['still_running'], $hold['kind']['key']]);
        $this->assertSame([[(int) $order->id, 'The figures are wrong']], $this->toldToStop);
        $this->assertSame(WorkforceOffice::STOPPED, $this->pastTheDoors(fn (): string => $this->oursOffice->refresh()->state), 'It is the one state of the office, wherever it was pressed.');

        $this->pastTheDoors(static fn () => $order->forceFill(['stage' => 'queued'])->save());
        $this->artisan('premier:workforce-governance')->assertSuccessful();
        $this->asks($this->guard, 'GET', 'emergency')->assertJsonPath('data.standing.0.state', 'rests');
    }

    #[Test]
    public function a_paused_office_is_foreseen_as_one_that_can_be_stopped(): void
    {
        $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'why' => 'Lunch'])->assertCreated();
        $foreseen = fn (string $kind): array => $this->asks($this->guard, 'GET', "emergency/foreseen?scope=office&kind={$kind}")->assertOk()->json('data');
        $this->assertSame([false, true], [$foreseen('pause')['may'], $foreseen('stop')['may']]);
        $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'Smoke'])->assertCreated();
        $this->assertSame(['it_rests_already'], array_column($foreseen('stop')['problems'], 'code'));
    }

    #[Test]
    public function work_a_person_may_not_read_is_stopped_by_them_all_the_same(): void
    {
        $order = $this->order($this->oursOffice, $one = $this->employ($this->oursOffice), ['stage' => 'running', 'needs' => [P::FINANCE_VIEW_PROFIT]]);
        $part = $this->order($this->oursOffice, $one, ['stage' => 'queued', 'parent_id' => $order->id, 'depth' => 1], $this->guard);
        $this->runs = true;
        $this->asks($this->guard, 'GET', 'emergency/foreseen?scope=office')->assertJsonPath('data.work.running', 1);
        $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'Smoke'])->assertCreated()->assertJsonPath('data.state', 'stopping')->assertJsonPath('data.still_running', 1);
        $this->assertSame([[(int) $order->id, 'Smoke']], $this->toldToStop);

        // A stop above it holds as well for somebody to whom that is not open.
        $this->pastTheDoors(fn () => DB::transaction(function () use ($order): void {
            app(HoldBook::class)->ends($this->oursOffice, 'office', null, $this->owner, 'It is over');
            app(HoldBook::class)->begins($this->oursOffice, 'run', (int) $order->id, 'Invented', $this->owner);
        }));
        $this->assertSame('run', $this->inOffice($this->oursOffice, $this->guard, fn (): ?string => app(Holds::class)->on(ActingFor::employee($one, $this->guard, $this->oursOffice, [], $part))?->scope));
    }

    #[Test]
    public function a_stop_holds_the_work_of_its_offices_before_it_looks_and_tells_what_runs_however_late_it_began(): void
    {
        $order = $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'queued']);
        $asked = [];
        DB::listen(static function (QueryExecuted $one) use (&$asked): void {
            $asked[] = match (true) {
                str_contains($one->sql, "hashtext('workforce.orders')") => 'the work of '.$one->bindings[0].' is held',
                str_contains($one->sql, 'for update'), str_contains($one->sql, 'from "workforce_orders"') => 'a row is read',
                default => null,
            };
        });
        $stops = function (Closure $does) use (&$asked): array {
            $asked = [];
            $this->pastTheDoors(static fn (): mixed => DB::transaction($does));
            $before = array_slice($asked = array_values(array_filter($asked)), 0, (int) array_search('a row is read', $asked, true));

            return array_values(array_unique($before));
        };
        $held = static fn (iterable $offices): array => collect($offices)->map(static fn (int $id): string => 'the work of '.$id.' is held')->all();
        $all = $this->pastTheDoors(static fn (): array => WorkforceOffice::query()->orderBy('id')->pluck('id')->map(intval(...))->all());
        // Whoever begins work asks for the holds with the same thing held, so one of the two comes first.
        $this->assertSame($held($all), $stops(fn () => app(HoldBook::class)->begins(null, 'everything', null, 'Invented', $this->owner, 'stop')));
        $this->assertSame($held([(int) $this->theirsOffice->id]), $stops(fn () => app(OfficeDesk::class)->put($this->theirsOffice, WorkforceOffice::STOPPED, $this->owner, 'Invented')));
        $this->pastTheDoors(fn () => app(HoldBook::class)->ends(null, 'everything', null, $this->owner, 'It is over'));

        $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'Smoke'])->assertCreated()->assertJsonPath('data.state', 'rests');
        $this->pastTheDoors(static fn () => $order->forceFill(['stage' => 'running'])->save());
        $told = $this->asks($this->guard, 'GET', 'emergency')->json('data.standing.0');
        $this->assertSame(['stopping', 1], [$told['state'], $told['still_running']]);
    }

    #[Test]
    public function of_a_stop_over_everything_each_reads_what_ran_in_offices_that_are_open_to_them(): void
    {
        $theirs = $this->employ($this->theirsOffice);
        array_map(fn (): WorkforceOrder => $this->order($this->theirsOffice, $theirs, ['stage' => 'running'], $this->stranger), [1, 2, 3]);
        $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'running']);
        $this->runs = true;
        $administers = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_ADMINISTER], [$this->books['ours']->id]);
        $center = fn (User $who, string $how, string $where = '', array $with = []): TestResponse => $this->callAs($who, $how, '/api/v1/workforce/center/emergency'.$where, $with);

        $told = $center($administers, 'GET', '/foreseen?scope=everything')->assertOk()->json('data');
        $this->assertSame([['running' => 1, 'waiting' => 0, 'employees' => 1, 'offices' => 1], ['offices_beyond_yours_rest_as_well']], [$told['work'], array_column($told['warnings'], 'key')]);
        $told = $center($this->owner, 'GET', '/foreseen?scope=everything')->assertOk()->json('data');
        $this->assertSame([4, 2, []], [$told['work']['running'], $told['work']['employees'], $told['warnings']]);

        $center($administers, 'POST', '', ['scope' => 'everything', 'why' => 'Smoke'])->assertUnprocessable()->assertJsonPath('problems', ['confirm_what_it_means']);
        $center($administers, 'POST', '', ['scope' => 'everything', 'why' => 'Smoke', 'confirmed' => ['offices_beyond_yours_rest_as_well']])->assertCreated()->assertJsonPath('data.ran', 1);
        $here = fn (): array => array_intersect_key($this->asks($this->guard, 'GET', 'emergency')->assertOk()->json('data.standing.0'), ['ran' => 0, 'still_running' => 0, 'state' => 0, 'confirmed_at' => 0]);
        $this->assertEquals(['ran' => 1, 'still_running' => 1, 'state' => 'stopping', 'confirmed_at' => null], $here());
        $this->pastTheDoors(fn () => WorkforceOrder::query()->where('office_id', $this->oursOffice->id)->update(['stage' => 'queued']));
        $this->assertEquals(['ran' => 1, 'still_running' => 0, 'state' => 'rests', 'confirmed_at' => null], $here(), 'That work of others still runs is not told here.');
        $this->assertSame([4, 3, 'stopping'], array_values(array_intersect_key($center($this->owner, 'GET')->assertOk()->json('data.standing.0'), ['ran' => 0, 'still_running' => 0, 'state' => 0])));
    }

    #[Test]
    public function whoever_may_pause_lets_go_on_and_a_stop_is_lifted_by_who_governs_with_a_reason(): void
    {
        $pause = $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'why' => 'Lunch'])->assertCreated()->assertJsonPath('data.kind.key', 'pause')->json('data.id');
        $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'why' => 'Lunch'])->assertUnprocessable()->assertJsonPath('problems', ['it_rests_already']);
        $this->asks($this->guard, 'POST', "emergency/{$pause}/lift")->assertOk()->assertJsonPath('data.state', 'lifted');

        $stop = $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'Smoke'])->assertCreated()->json('data');
        $this->assertSame([], $stop['may']);
        $this->asks($this->guard, 'POST', "emergency/{$stop['id']}/lift", ['why' => 'It is over'])->assertForbidden();
        $this->asks($this->governor, 'POST', "emergency/{$stop['id']}/lift")->assertUnprocessable()->assertJsonPath('problems', ['say_why_it_goes_on']);
        $this->asks($this->governor, 'POST', "emergency/{$stop['id']}/lift", ['why' => 'It is over'])->assertOk()->assertJsonPath('data.lifted_why', 'It is over');
        $this->assertSame(WorkforceOffice::ON, $this->pastTheDoors(fn (): string => $this->oursOffice->refresh()->state));
    }

    #[Test]
    public function a_paused_employee_is_the_suspended_one_of_the_registry_and_comes_back_as_it_was(): void
    {
        $one = $this->employ($this->oursOffice);
        $hold = $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'employee', 'target' => $one->id, 'why' => 'It repeats itself'])->assertCreated()->json('data');
        $state = fn (): string => $this->pastTheDoors(static fn (): string => $one->refresh()->state);

        $this->assertSame([WorkforceDeployment::SUSPENDED, (int) $one->id], [$state(), $hold['about']['id']]);
        $this->asks($this->guard, 'POST', "emergency/{$hold['id']}/lift")->assertOk();
        $this->assertSame(WorkforceDeployment::ACTIVE, $state());
    }

    #[Test]
    public function under_a_paused_piece_of_work_nothing_of_it_begins_and_the_rest_goes_on(): void
    {
        $one = $this->employ($this->oursOffice);
        [$whole, $other] = [$this->order($this->oursOffice, $one, ['stage' => 'planned']), $this->order($this->oursOffice, $one, ['stage' => 'planned'])];
        $part = $this->order($this->oursOffice, $one, ['stage' => 'planned', 'parent_id' => $whole->id, 'depth' => 1]);
        $hold = $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'run', 'target' => $whole->id, 'why' => 'Wrong books'])->assertCreated()->json('data.id');

        $this->assertSame(['it_is_held'], $this->goOn($part));
        $this->assertSame([], $this->goOn($other));
        $this->asks($this->guard, 'POST', "emergency/{$hold}/lift")->assertOk();
        $this->assertSame(Stage::Planned, $this->stageOf($part), 'Lifting begins nothing.');
        $this->assertSame([], $this->goOn($part));
    }

    #[Test]
    public function a_result_that_comes_after_an_emergency_stop_waits_for_a_person(): void
    {
        $one = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $one, ['stage' => 'running', 'stage_at' => now()->subMinutes(5)]);
        $this->passed[(int) $order->id] = 1;
        $hold = $this->asks($this->guard, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'stop', 'why' => 'Smoke'])->assertCreated()->json('data.id');
        $this->asks($this->governor, 'POST', "emergency/{$hold}/lift", ['why' => 'It is over'])->assertOk();

        $done = fn (): array => $this->board(static fn (OrderBoard $board): array => $board->move($order, Stage::Completed, Actor::platform(), facts: ['deliverable' => 1]));
        $this->assertSame([], $done());
        $this->assertSame([Stage::InReview, OrderBoard::AFTER_A_STOP], $this->pastTheDoors(static fn (): array => [$order->refresh()->stage, $order->stage_reason]));
        $this->assertSame(['a_person_looks_at_it_first'], $done());
    }

    #[Test]
    public function whoever_puts_the_legal_officer_to_rest_reads_first_what_nobody_follows_up_meanwhile(): void
    {
        $legal = $this->employ($this->oursOffice);
        $this->pastTheDoors(static fn () => $legal->employee()->firstOrFail()->forceFill(['officer' => 'legal'])->save());
        $asked = ['scope' => 'office', 'kind' => 'stop', 'why' => 'Smoke'];

        $this->asks($this->guard, 'GET', 'emergency/foreseen?scope=office')->assertJsonPath('data.warnings.0.key', 'the_law_is_followed_up_by_nobody');
        $this->asks($this->guard, 'POST', 'emergency', $asked)->assertUnprocessable()->assertJsonPath('problems', ['confirm_what_it_means']);
        $this->asks($this->guard, 'POST', 'emergency', $asked + ['confirmed' => ['the_law_is_followed_up_by_nobody']])->assertCreated();
    }

    #[Test]
    public function everything_is_stopped_by_who_reaches_every_office_and_told_in_each_without_who_and_why(): void
    {
        $everything = fn (User $who, string $how, string $where = '', array $with = []): TestResponse => $this->callAs($who, $how, '/api/v1/workforce/center/emergency'.$where, $with);
        $asked = ['scope' => 'everything', 'why' => 'A key was lost'];
        $everything($this->guard, 'POST', '', $asked)->assertForbidden();
        $hold = $everything($this->owner, 'POST', '', $asked)->assertCreated()->assertJsonPath('data.kind.key', 'stop')->json('data.id');

        $told = $this->asks($this->guard, 'GET', 'emergency')->assertOk()->json('data.standing.0');
        $this->assertSame(['everything', null, null, []], [$told['scope']['key'], $told['why'], $told['asked_by'], $told['may']]);
        $offices = $this->pastTheDoors(static fn (): int => WorkforceOffice::query()->where('state', '<>', 'off')->count());
        $this->assertSame($offices, WorkforceEvent::query()->withoutGlobalScopes()->where('type', 'hold.placed')->distinct()->count('office_id'));

        // What the older centers do goes on.
        $this->callAs($this->owner, 'GET', "/api/v1/strategy/companies/{$this->ours->id}/requests")->assertOk();
        $this->asks($this->governor, 'POST', "emergency/{$hold}/lift", ['why' => 'It is over'])->assertNotFound();
        $everything($this->owner, 'POST', "/{$hold}/lift")->assertUnprocessable()->assertJsonPath('problems', ['say_why_it_goes_on']);
        $everything($this->owner, 'POST', "/{$hold}/lift", ['why' => 'It was found'])->assertOk();
    }

    #[Test]
    public function where_no_page_opens_the_same_stop_is_placed_from_the_server_in_the_name_of_somebody_who_may(): void
    {
        $order = $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'running']);
        $stop = fn (array $with): int => Artisan::call('premier:workforce-stop', $with + ['--because' => 'The pages do not open']);
        $holds = fn (): array => $this->pastTheDoors(static fn (): array => WorkforceHold::query()->withoutGlobalScopes()->whereNull('lifted_at')->orderBy('id')->get()->map(static fn (WorkforceHold $one): array => [$one->scope, $one->kind, $one->office_id])->all());
        $ours = ['--office' => (string) $this->oursOffice->id];

        // It says first what would rest, and without the word for it nothing does.
        $this->assertSame(0, $stop($ours + ['--by' => $this->guard->email]));
        $this->assertStringContainsString('Pieces of work that run: 1, that wait: 0.', Artisan::output());
        $this->assertSame(2, $stop(['--write' => true]));
        $this->assertSame(2, $stop(['--by' => 'nobody@example.test', '--write' => true]));
        $this->assertSame(2, $stop(['--by' => $this->owner->email, '--office' => '999999', '--write' => true]));
        $this->assertSame(1, $stop(['--by' => $this->guard->email, '--write' => true]), 'Whoever may stop one office does not stop all of them.');
        $this->assertSame(1, $stop(['--by' => $this->owner->email, '--write' => true, '--because' => '']), 'It asks why.');
        $this->assertSame([], $holds());

        $this->assertSame(0, $stop($ours + ['--by' => $this->guard->email, '--write' => true]));
        $this->assertSame([['office', 'stop', (int) $this->oursOffice->id]], $holds());
        $this->assertNotSame(WorkforceOffice::ON, $this->pastTheDoors(fn (): string => $this->oursOffice->fresh()->state));
        $this->assertSame(WorkforceOffice::ON, $this->pastTheDoors(fn (): string => $this->theirsOffice->fresh()->state));
        $this->assertNotNull($this->pastTheDoors(static fn () => app(Holds::class)->onTheWork($order->fresh())));

        $this->assertSame(0, $stop(['--by' => $this->owner->email, '--write' => true]));
        $this->assertSame([['office', 'stop', (int) $this->oursOffice->id], ['everything', 'stop', null]], $holds());
        // The page shows it, with why and by whom, and lets it go on.
        $this->callAs($this->owner, 'GET', '/api/v1/workforce/center/emergency')->assertOk()->assertJsonPath('data.standing.0.why', 'The pages do not open');
    }

    #[Test]
    public function research_a_provider_and_a_model_have_one_switch_seen_from_two_pages(): void
    {
        $provider = AiProvider::query()->create(['key' => 'invented', 'name' => 'Invented', 'name_ar' => 'مبتكر', 'kind' => AiProvider::KIND_MOCK, 'is_enabled' => true]);
        $turn = fn (User $who, array $what): TestResponse => $this->asks($who, 'PUT', 'emergency/switches', $what + ['why' => 'Smoke']);

        $turn($this->guard, ['what' => 'provider', 'id' => $provider->id, 'on' => false])->assertForbidden();
        $turn($this->owner, ['what' => 'provider', 'id' => $provider->id, 'on' => false])->assertOk();
        $this->assertFalse($provider->refresh()->is_enabled);

        $turn($this->owner, ['what' => 'research_everywhere', 'on' => false])->assertUnprocessable()->assertJsonPath('problems', ['confirm_what_it_means']);
        $turn($this->owner, ['what' => 'research_everywhere', 'on' => false, 'confirmed' => ['the_law_is_not_read_meanwhile']])->assertOk();
        $this->assertTrue(app(ResearchPauses::class)->stopsEverything());
        app(ResearchPauses::class)->everywhereIs(null, $this->owner);
        $switches = $this->asks($this->owner, 'GET', 'emergency')->json('data.switches');
        $this->assertTrue($switches[0]['on'], 'What the older page lets go on is on here as well.');
        $this->asks($this->guard, 'GET', 'emergency')->assertJsonPath('data.switches', [])->assertJsonPath('data.everywhere', false);
        $this->asks($this->owner, 'GET', 'emergency')->assertJsonPath('data.everywhere', true);
    }

    /** @return array<int|string, string> */
    private function goOn(WorkforceOrder $order): array
    {
        return $this->board(fn (OrderBoard $board): array => $board->goOn($order, ActingFor::person($this->insider, $this->oursOffice)));
    }

    private function stageOf(WorkforceOrder $order): Stage
    {
        return $this->pastTheDoors(static fn (): Stage => $order->refresh()->stage);
    }

    private function board(Closure $does): array
    {
        return $this->inOffice($this->oursOffice, $this->insider, static fn (): array => $does(app(OrderBoard::class)));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
