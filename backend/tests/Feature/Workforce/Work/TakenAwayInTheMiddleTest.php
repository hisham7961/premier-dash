<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\PurseOfARun;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Costs\WhyNot;
use App\Domain\Workforce\Governance\Hold;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\RunTurns;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What work rests on is asked again before every step, and taken away it stops there: a hold, an office, a person, an employee, a budget. */
final class TakenAwayInTheMiddleTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    /** @var array{held: bool} */
    private array $holds = ['held' => false];

    protected function setUp(): void
    {
        parent::setUp();
        $this->itIsNoonInTheOffices();
        $this->openTheOffices();
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);
        $this->app->instance(Holds::class, new class($this->holds) implements Holds
        {
            /** @param  array{held: bool}  $now */
            public function __construct(private array &$now) {}

            public function on(ActingFor $acting): ?Hold
            {
                return $this->now['held'] ? (new ReflectionClass(Hold::class))->newInstanceWithoutConstructor() : null;
            }
        });
    }

    #[Test]
    public function held_it_lies_by_with_what_it_made_and_goes_on_there_without_another_attempt(): void
    {
        $order = $this->inTwoSteps(function (): void {
            $this->holds['held'] = true;
        });
        $this->work();
        $run = $this->lastRun($order);
        self::assertSame([Stage::Queued, 'held', 'queued', null], [$this->stageOf($order), $order->stage_reason, $run->state, $run->outcome]);
        self::assertNotNull($run->not_before);

        $this->holds['held'] = false;
        $this->travel(2)->minutes();
        $this->work();
        $run = $this->lastRun($order);
        self::assertSame([Stage::Completed, 1, 1, 1], [$this->stageOf($order), $run->number, $run->attempt, $order->attempts], (string) $order->stage_reason);
        self::assertSame([1, 1], [$this->skillsHere->times('executive_brief'), $this->skillsHere->times('business_signals')]);
    }

    #[Test]
    public function an_office_that_rests_begins_nothing_and_what_ran_goes_on_when_it_does(): void
    {
        $order = $this->inTwoSteps(fn () => $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED));
        $this->work();
        self::assertSame([Stage::Waiting, 'the_office_rests'], [$this->stageOf($order), $order->stage_reason]);

        $this->travel(10)->minutes();
        $this->work();
        self::assertSame(0, $this->skillsHere->times('business_signals'), 'It rests.');
        $this->putOffice($this->oursOffice, WorkforceOffice::ON);
        // What waits for its office is found again by the round over all open work.
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->work();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        self::assertSame(1, $this->skillsHere->times('executive_brief'));
    }

    #[Test]
    public function somebody_whose_account_was_closed_has_nothing_more_done_for_them(): void
    {
        $order = $this->inTwoSteps(fn () => $this->insider->forceFill(['is_active' => false])->save());
        $this->work();
        self::assertSame([Stage::Blocked, 'the_person_behind_it_is_gone'], [$this->stageOf($order), $order->stage_reason]);
        self::assertSame(0, $this->skillsHere->times('business_signals'));
        self::assertSame('blocked', $this->lastRun($order)->outcome);
        $this->travel(1)->hours();
        $this->work();
        self::assertSame(1, $this->skillsHere->times('executive_brief'));
    }

    #[Test]
    public function an_employee_who_was_suspended_does_nothing_more(): void
    {
        $order = $this->inTwoSteps(fn () => $this->pastTheDoors(static fn () => WorkforceDeployment::query()->update(['state' => WorkforceDeployment::SUSPENDED])));
        $this->work();
        self::assertSame([Stage::Blocked, 'the_employee_is_not_at_work'], [$this->stageOf($order), $order->stage_reason]);
        self::assertSame(0, $this->skillsHere->times('business_signals'));
    }

    #[Test]
    public function a_right_that_is_taken_is_gone_at_the_next_step(): void
    {
        $holds = [];
        $this->skillsDo([
            'executive_brief' => function (ActingFor $acting) use (&$holds): SkillResult {
                $holds[] = OfficesInReach::holdsFor($acting->user, P::REPORTS_VIEW_COMBINED, $acting->office);
                $this->insider->permissionOverrides()->detach(DB::table('permissions')->where('key', P::REPORTS_VIEW_COMBINED)->value('id'));

                return self::found();
            },
            'business_signals' => function (ActingFor $acting) use (&$holds): SkillResult {
                $holds[] = OfficesInReach::holdsFor($acting->user, P::REPORTS_VIEW_COMBINED, $acting->office);

                return self::found();
            },
        ]);
        $this->queued($this->oursOffice, 'area_brief');
        $this->work();
        self::assertSame([true, false], $holds);
    }

    /** @return iterable<string, array{0: string, 1: string}> what is taken, and the office the work is of */
    public static function whatIsTaken(): iterable
    {
        yield 'the company of the person it is done for' => ['the_company', 'oursOffice'];
        yield 'one of the two sets of books of that company' => ['half_of_it', 'twoBooksOffice'];
        yield 'one company of the group' => ['the_company', 'groupOffice'];
        yield 'the right to the office of a group' => ['the_group', 'groupOffice'];
        yield 'the right to the center' => ['the_center', 'oursOffice'];
        yield 'the employee, who is suspended' => ['the_employee', 'oursOffice'];
        yield 'the office, which is turned off' => ['office_off', 'oursOffice'];
        yield 'the center, which is turned off' => ['center_off', 'oursOffice'];
    }

    #[Test]
    #[DataProvider('whatIsTaken')]
    public function taken_away_in_the_middle_the_next_step_is_not_begun_and_nothing_is_handed_over(string $what, string $office): void
    {
        $order = $this->inTwoSteps(fn () => $this->take($what, $this->{$office}), $this->{$office});
        $this->work();
        $this->travel(10)->minutes();
        $this->work();

        self::assertSame([1, 0], [$this->skillsHere->times('executive_brief'), $this->skillsHere->times('business_signals')], (string) $order->refresh()->stage_reason);
        self::assertNotSame(Stage::Completed, $this->stageOf($order));
        self::assertSame(0, $this->results($order)->where('state', WorkforceDeliverable::PASSED)->count());
    }

    /** What comes out of the last step is on its way when nobody may have it any more. */
    #[Test]
    #[DataProvider('whatIsTaken')]
    public function taken_away_during_the_last_step_the_result_is_not_delivered(string $what, string $office): void
    {
        $this->skillsDo(['sales' => function () use ($what, $office): SkillResult {
            $this->take($what, $this->{$office});

            return self::found();
        }]);
        $order = $this->queued($this->{$office});
        $this->work();

        self::assertSame(1, $this->skillsHere->times('sales'));
        self::assertNotSame(Stage::Completed, $this->stageOf($order));
        self::assertSame(0, $this->results($order)->where('state', WorkforceDeliverable::PASSED)->count());
        self::assertSame(0, DB::table('notifications')->where('user_id', $this->insider->id)->where('type', 'like', 'workforce_%')->where('created_at', '>=', now()->subMinute())
            ->whereRaw('data::text like ?', ['%"order_id": '.$order->id.'%'])->count());
    }

    private function take(string $what, WorkforceOffice $office): void
    {
        $right = static fn (string $one): int => (int) DB::table('permissions')->where('key', $one)->value('id');

        match ($what) {
            'the_company' => $this->insider->companies()->detach($this->books['ours']->id),
            'half_of_it' => $this->insider->companies()->detach($this->books['riyadh']->id),
            'the_group' => $this->insider->permissionOverrides()->detach($right(P::WORKFORCE_VIEW_GROUP)),
            'the_center' => $this->insider->permissionOverrides()->detach($right(P::WORKFORCE_VIEW)),
            'the_employee' => self::assertSame([], $this->inOffice($office, $this->owner, fn (): array => app(StaffDesk::class)->move(WorkforceDeployment::query()->where('office_id', $office->id)->firstOrFail(), WorkforceDeployment::SUSPENDED, $this->owner, 'Invented'))),
            'office_off' => $this->putOffice($office->refresh(), WorkforceOffice::OFF),
            'center_off' => $this->turnTheWorkforce(false),
        };
    }

    #[Test]
    public function without_a_budget_it_waits_for_the_day_that_has_one_or_for_somebody(): void
    {
        foreach ([['day_is_full', now()->addHours(3)->toImmutable(), Stage::RetryScheduled], ['no_budget', null, Stage::Blocked]] as [$why, $again, $stage]) {
            $left = true;
            $this->app->instance(PursesOfRuns::class, $this->purses($left, $why, $again));
            $order = $this->inTwoSteps(function () use (&$left): void {
                $left = false;
            });
            $this->work();
            self::assertSame([$stage, $why], [$this->stageOf($order), $order->stage_reason]);
            self::assertSame(0, $this->skillsHere->times('business_signals'));
            $again === null || self::assertSame($again->getTimestamp(), $order->retry_at->getTimestamp());
        }
    }

    #[Test]
    public function days_without_a_budget_use_up_no_attempt(): void
    {
        $left = false;
        $this->app->instance(PursesOfRuns::class, $this->purses($left, WhyNot::OFFICE_LIMIT, now()->addMinutes(30)->toImmutable()));
        $order = $this->inTwoSteps(static function (): void {});

        foreach (range(1, 5) as $_) {
            $this->work();
            self::assertSame([Stage::RetryScheduled, WhyNot::OFFICE_LIMIT, 1], [$this->stageOf($order), $order->stage_reason, $order->attempts]);
            $this->travel(1)->hours();
        }

        $left = true;
        $this->work();
        self::assertSame([Stage::Completed, 1], [$this->stageOf($order), $order->attempts], (string) $order->stage_reason);
    }

    #[Test]
    public function where_more_waits_than_may_run_what_is_critical_begins_before_what_is_routine_and_the_oldest_of_the_same_kind_first(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $give = function (WorkforceOffice $office, string $priority): int {
            $this->travel(5)->seconds();

            return (int) $this->queued($office, order: ['priority' => $priority])->id;
        };
        $first = $give($this->oursOffice, 'normal');
        [$older, $newer] = [$give($this->oursOffice, 'normal'), $give($this->oursOffice, 'normal')];
        [$pressing, $pressingToo] = [$give($this->oursOffice, 'urgent'), $give($this->oursOffice, 'urgent')];
        $this->artisan('premier:workforce-turns');
        $run = fn (): ?int => ($its = app(RunTurns::class)->claim()) === null ? null : $this->pastTheDoors(static fn (): int => (int) WorkforceRun::query()->findOrFail($its['run'])->order_id);
        $isOver = fn (int $order): int => $this->pastTheDoors(static fn (): int => WorkforceRun::query()->where('order_id', $order)->update(['state' => 'ended', 'outcome' => 'completed', 'ended_at' => now(), 'lease' => null, 'lease_until' => null])
            + WorkforceOrder::query()->whereKey($order)->update(['stage' => 'cancelled', 'stage_reason' => 'not_needed']));

        foreach ([$pressing, $pressingToo, $first, $older, $newer] as $is) {
            self::assertSame($is, $run());
            $isOver($is);
        }

        // Of several offices too: critical work does not wait because its office has something under way already.
        [$under, $others] = [$give($this->oursOffice, 'normal'), $give($this->twoBooksOffice, 'normal')];
        $this->artisan('premier:workforce-turns');
        self::assertEqualsCanonicalizing([$under, $others], [$run(), $run()]);
        // The other office was served last.
        $this->pastTheDoors(static fn (): int => WorkforceRun::query()->where('order_id', $others)->update(['heard_at' => now()->addSecond()]));
        $quiet = $give($this->theirsOffice, 'normal');
        $now = $give($this->oursOffice, 'urgent');
        $this->artisan('premier:workforce-turns');
        self::assertSame($now, $run(), "It goes before {$quiet}, whose office has nothing under way.");
    }

    #[Test]
    public function no_office_takes_the_whole_lane_and_no_employee_does_more_at_once_than_it_may(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $claims = [];
        $layla = $this->employ($this->oursOffice, ['skills' => [['key' => 'sales', 'version' => 1]]]);

        foreach ([$layla, $layla, null, null] as $for) {
            $this->queued($this->oursOffice, order: ['priority' => 'urgent'], for: $for);
        }

        $late = $this->queued($this->twoBooksOffice, order: ['priority' => 'low']);
        $this->artisan('premier:workforce-turns');
        self::assertCount(3, Queue::pushed(CarryARun::class));

        for ($i = 0; $i < 5; $i++) {
            $claims[] = app(RunTurns::class)->claim()['run'] ?? null;
        }

        $runs = $this->pastTheDoors(static fn () => WorkforceRun::query()->findMany(array_filter($claims))->keyBy('id'));
        self::assertCount(3, $runs, 'Three places, and no more.');
        self::assertSame($late->id, $runs[$claims[1]]->order_id, 'The office without any comes before the second of another.');
        self::assertCount(2, $runs->where('office_id', $this->oursOffice->id));
        self::assertCount(2, $runs->where('office_id', $this->oursOffice->id)->pluck('deployment_id')->unique());
    }

    #[Test]
    public function what_changed_in_what_it_was_asked_with_is_worked_out_again_and_nothing_else(): void
    {
        $this->skillsDo(['sales' => self::found(), 'cash_position' => self::found('9.000', 'cash')], ['sales' => ['input' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]]]);
        $order = $this->queued($this->oursOffice, input: ['skill' => ['limit' => 5]]);
        $this->work();
        $by = ActingFor::person($this->insider, $this->oursOffice);
        self::assertSame([], $this->pastTheDoors(fn (): array => $this->boardOf()->reopen($order->refresh(), $by, 'Once more')));
        $this->pastTheDoors(fn (): array => $this->boardOf()->goOn($order->refresh(), $by));
        $this->work();
        self::assertSame([Stage::Completed, 1], [$this->stageOf($order), $this->skillsHere->times('sales')], (string) $order->stage_reason);
        self::assertSame('kept', $this->lastRun($order)->steps->firstWhere('kind', 'skill')->state);
        self::assertSame([1, 2], $this->results($order)->pluck('number')->all());

        $this->pastTheDoors(function () use ($order, $by): void {
            self::assertSame([], $this->boardOf()->reopen($order->refresh(), $by, 'Fewer of them'));
            self::assertSame([], $this->boardOf()->redirect($order->refresh(), $by, ['input' => ['skill' => ['limit' => 3]]], 'Fewer of them'));
            $this->boardOf()->goOn($order->refresh(), $by);
        });
        $this->work();
        self::assertSame([5, 3], array_column(array_column($this->skillsHere->asked, 'input'), 'limit'));
        self::assertSame(2, $this->results($order)->last()->plan_version);
    }

    #[Test]
    public function results_of_other_work_are_joined_side_by_side_and_a_difference_is_said(): void
    {
        $skills = $this->skillsDo(['sales' => self::found('100.000')]);
        $one = $this->queued($this->oursOffice);
        $this->work();
        $skills->do['sales'] = static fn (): SkillResult => self::found('90.000');
        $two = $this->queued($this->oursOffice);
        $this->work();

        $joins = $this->employ($this->oursOffice, ['skills' => []], ['template_key' => Methods::all()['join_results']->roles[0], 'template_version' => 1]);
        $order = $this->order($this->oursOffice, $joins, ['stage' => 'queued', 'input' => ['method' => 'join_results'], 'expects' => ['result' => 'Both']]);
        $this->pastTheDoors(function () use ($order, $one, $two): void {
            foreach ([$one, $two] as $needed) {
                $order->waitsFor()->attach($needed->id, ['kind' => 'result', 'office_id' => $this->oursOffice->id]);
            }
        });
        $this->work();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        $made = $this->results($order)->sole()->content;
        self::assertSame(['100.000', '90.000'], array_map(static fn (array $of): string => $of['figure']['value'] ?? $of['value'], $made['figures']));
        self::assertSame('disagree.net_sales', $made['findings'][0]['key']);
        self::assertCount(2, array_filter($made['sources'], static fn (array $of): bool => $of['kind'] === 'work_result'));
    }

    /** Two steps, and in the first of them this happens. */
    private function inTwoSteps(\Closure $meanwhile, ?WorkforceOffice $office = null): WorkforceOrder
    {
        $isFirst = true;
        $this->skillsDo(['executive_brief' => static function () use ($meanwhile, &$isFirst): SkillResult {
            $isFirst && $meanwhile();
            $isFirst = false;

            return self::found();
        }, 'business_signals' => self::found('3', 'signals')]);

        return $this->queued($office ?? $this->oursOffice, 'area_brief');
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }

    private function purses(bool &$left, string $why, ?CarbonImmutable $again): PursesOfRuns
    {
        $purse = new class($left, $why, $again) implements PurseOfARun
        {
            public function __construct(private bool &$left, private readonly string $why, private readonly ?CarbonImmutable $again) {}

            public function allows(Amounts $next): bool
            {
                return $this->left;
            }

            public function taken(): Amounts
            {
                return Amounts::nothing();
            }

            public function left(): Amounts
            {
                return Amounts::nothing();
            }

            public function close(): void {}

            public function why(): string
            {
                return $this->why;
            }

            public function again(): ?CarbonImmutable
            {
                return $this->again;
            }
        };

        return new class($purse) implements PursesOfRuns
        {
            public function __construct(private readonly PurseOfARun $purse) {}

            public function open(ActingFor $acting, Amounts $estimate): PurseOfARun
            {
                return $this->purse;
            }

            public function ofRun(int $run, ActingFor $acting, Amounts $estimate): PurseOfARun
            {
                return $this->purse;
            }
        };
    }
}
