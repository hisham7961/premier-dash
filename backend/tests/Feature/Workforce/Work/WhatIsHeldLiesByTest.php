<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Gates;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\Checked;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\Results;
use App\Domain\Workforce\Work\RunTurns;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceHold;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Pauses and stops as somebody presses them, over work that is under way: nothing here answers in place of the holds. */
final class WhatIsHeldLiesByTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        // Hours go by here, and the day of the office must not end among them: what was read on another day is read again.
        $this->travelTo(CarbonImmutable::now('UTC')->startOfDay()->addHours(8));
        $this->openTheOffices([P::WORKFORCE_STOP, P::WORKFORCE_ASSIGN]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        $this->testsSay(true);
        Queue::fake([CarryARun::class]);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: Stage}> what is held, why it waits, and where it stands in the end: over everything there is only the emergency stop */
    public static function scopes(): iterable
    {
        yield 'one piece of work' => [WorkforceHold::RUN, 'it_is_held', Stage::Completed];
        yield 'an employee' => [WorkforceHold::EMPLOYEE, 'it_is_held', Stage::Completed];
        yield 'an office' => [WorkforceHold::OFFICE, 'the_office_rests', Stage::Completed];
        yield 'everything' => [WorkforceHold::EVERYTHING, 'the_office_rests', Stage::InReview];
    }

    #[Test]
    #[DataProvider('scopes')]
    public function held_in_the_middle_it_comes_to_rest_and_goes_on_from_its_last_step_after_the_lift(string $scope, string $why, Stage $end): void
    {
        $hold = null;
        $order = $this->inTwoSteps(function (ActingFor $acting) use (&$hold, $scope): void {
            $hold = $this->hold($scope, ['run' => (int) $acting->order->id, 'employee' => (int) $acting->deployment->id][$scope] ?? null);
        });
        $this->work();
        self::assertSame([Stage::Waiting, $why, WorkforceRun::QUEUED, null], [$this->stageOf($order), $order->stage_reason, $this->lastRun($order)->state, $this->lastRun($order)->outcome]);

        $this->artisan('premier:workforce-governance');
        self::assertNotNull($this->pastTheDoors(static fn () => $hold->refresh()->confirmed_at), 'It is confirmed that nothing runs under it any more.');

        $this->travel(2)->hours();
        $this->round();
        self::assertSame([Stage::Waiting, 0], [$this->stageOf($order), $this->skillsHere->times('business_signals')]);

        $this->lift($hold);
        $this->round();
        $run = $this->lastRun($order);
        self::assertSame([$end, 1, 1], [$this->stageOf($order), $run->number, $order->attempts], (string) $order->stage_reason);
        // After two hours the first step is asked once more only where its day or its books moved, which they did not.
        self::assertSame([1, 1], [$this->skillsHere->times('executive_brief'), $this->skillsHere->times('business_signals')]);
    }

    #[Test]
    public function held_in_the_queue_it_waits_and_begins_after_the_lift(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->artisan('premier:workforce-turns');
        $hold = $this->hold(WorkforceHold::RUN, (int) $order->id);
        $this->aWorkerComes();
        self::assertSame([Stage::Waiting, 'it_is_held', 0], [$this->stageOf($order), $order->stage_reason, $order->attempts]);

        $this->travel(10)->minutes();
        self::assertSame(0, $this->pastTheDoors(static fn (): int => app(RunTurns::class)->waiting()), 'Nobody is called for what is held.');
        $this->lift($hold);
        $this->round();
        self::assertSame([Stage::Completed, 1], [$this->stageOf($order), $order->attempts], (string) $order->stage_reason);
    }

    #[Test]
    public function held_in_the_moment_it_begins_it_lies_by_and_goes_on_at_once_after_the_lift(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $hold = null;
        $this->app->instance(Gates::class, new class(function () use (&$hold, $order): bool {
            $wasFree = $hold === null;
            $hold ??= $this->hold(WorkforceHold::RUN, (int) $order->id);

            return $wasFree;
        }) implements Gates
        {

            public function __construct(private readonly Closure $press) {}

            public function before(ActingFor $acting, WorkforceOrder $order): Checked
            {
                return ($this->press)() ? new Checked(false, [['key' => 'may_be_worked_on', 'passed' => false, 'why' => 'held']], 'none') : new Checked(true, [], 'none');
            }

            public function after(int $deliverable): Checked
            {
                return new Checked(true, [], 'none');
            }
        });
        $this->work();
        self::assertSame([Stage::Waiting, WorkforceRun::QUEUED], [$this->stageOf($order), $this->lastRun($order)->state], (string) $order->stage_reason);

        // Not after the minutes it was sent to rest for: whoever lifts it sees it go on.
        $this->lift($hold);
        $this->round();
        self::assertSame([Stage::Completed, 1, 1], [$this->stageOf($order), $order->attempts, $this->lastRun($order)->number], (string) $order->stage_reason);
    }

    #[Test]
    public function held_while_its_worker_is_gone_it_lies_by_at_once(): void
    {
        $order = $this->inTwoSteps(static function (): void {});
        $this->artisan('premier:workforce-turns');
        $mine = app(RunTurns::class)->claim();
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($order->id)->update(['stage' => 'running', 'stage_at' => now(), 'attempts' => 1]));
        $this->pastTheDoors(static fn () => WorkforceRun::query()->whereKey($mine['run'])->update(['began_at' => now()]));
        $this->travel(10)->minutes();

        $hold = $this->hold(WorkforceHold::RUN, (int) $order->id);
        self::assertNotNull($hold->confirmed_at);
        self::assertSame([Stage::Waiting, WorkforceRun::QUEUED], [$this->stageOf($order), $this->lastRun($order)->state]);
        $this->lift($hold);
        $this->round();
        self::assertSame([Stage::Completed, 1, 1], [$this->stageOf($order), $order->attempts, $this->lastRun($order)->number]);
    }

    #[Test]
    public function what_is_called_off_while_it_is_held_is_called_off(): void
    {
        $order = $this->inTwoSteps(function (ActingFor $acting): void {
            $this->hold(WorkforceHold::RUN, (int) $acting->order->id);
            $this->pastTheDoors(fn () => $this->boardOf()->cancel(WorkforceOrder::query()->sole(), ActingFor::person($this->insider, $this->oursOffice), 'Not wanted'));
            // A second hold over what is ending already changes nothing about its end.
            $this->hold(WorkforceHold::OFFICE, null);
        });
        $this->work();
        self::assertSame([Stage::Cancelled, 'cancelled'], [$this->stageOf($order), $this->lastRun($order)->outcome]);
    }

    #[Test]
    public function work_that_is_told_as_running_and_that_nobody_carries_is_taken_up_by_the_round_of_the_minute(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $order = $this->queued($this->oursOffice);
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($order->id)->update(['stage' => 'running', 'stage_at' => now(), 'attempts' => 1]));
        $this->work();
        self::assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
    }

    #[Test]
    public function what_an_emergency_stop_met_at_its_last_check_counts_once_a_person_has_looked_at_it(): void
    {
        $this->skillsDo(['sales' => self::found()]);
        $this->checksSay(function (): Checked {
            $this->travel(5)->seconds();
            $this->lift($this->hold(WorkforceHold::OFFICE, null, WorkforceHold::STOP));

            return new Checked(true, [], 'none');
        });
        $order = $this->queued($this->oursOffice);
        $this->work();
        $made = $this->results($order)->sole();
        self::assertSame([Stage::InReview, OrderBoard::AFTER_A_STOP, 'in_review', 'in_review'], [$this->stageOf($order), $order->stage_reason, $made->state, $this->lastRun($order)->outcome]);
        self::assertSame([(int) $made->id], array_column($this->reviewsAsked, 'deliverable'));

        self::assertSame([], $this->pastTheDoors(fn (): array => app(Results::class)->settle((int) $made->id, 'passed', ActingFor::person($this->owner, $this->oursOffice->refresh()))));
        self::assertSame([Stage::Completed, 'passed'], [$this->stageOf($order), $this->results($order)->sole()->state]);
    }

    #[Test]
    public function what_was_begun_before_an_emergency_stop_and_finished_after_it_waits_for_a_person_too(): void
    {
        $hold = null;
        $order = $this->inTwoSteps(function () use (&$hold): void {
            $this->travel(5)->seconds();
            $hold = $this->hold(WorkforceHold::OFFICE, null, WorkforceHold::STOP);
        });
        $this->work();
        $this->lift($hold);
        $this->round();
        self::assertSame([Stage::InReview, OrderBoard::AFTER_A_STOP, 'in_review'], [$this->stageOf($order), $order->stage_reason, $this->results($order)->sole()->state]);
    }

    private function hold(string $scope, ?int $target, ?string $kind = null): WorkforceHold
    {
        $office = $scope === WorkforceHold::EVERYTHING ? null : $this->oursOffice->refresh();
        [$hold, $problems] = app(OfficeContext::class)->upkeep(fn (): array => app(HoldDesk::class)->place($office, $scope, $target, 'Look first', $this->owner, $kind));
        self::assertSame([], $problems);

        return $hold;
    }

    private function lift(WorkforceHold $hold): void
    {
        $office = $hold->scope === WorkforceHold::EVERYTHING ? null : $this->oursOffice->refresh();
        self::assertSame([], app(OfficeContext::class)->upkeep(fn (): array => app(HoldDesk::class)->lift($hold->refresh(), $office, $this->owner, 'It is over')));
    }

    /** Two steps, and in the first of them this happens. */
    private function inTwoSteps(Closure $meanwhile): WorkforceOrder
    {
        $isFirst = true;
        $this->skillsDo(['executive_brief' => static function (ActingFor $acting) use ($meanwhile, &$isFirst): SkillResult {
            $isFirst && $meanwhile($acting);
            $isFirst = false;

            return self::found();
        }, 'business_signals' => self::found('3', 'signals')]);

        return $this->queued($this->oursOffice, 'area_brief');
    }

    private function round(): void
    {
        $this->travel(2)->minutes();
        $this->artisan('premier:workforce-orders');
        $this->work();
    }

    private function work(): void
    {
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();
    }
}
