<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Access\Book;
use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Officer\Pausing;
use App\Domain\Strategy\Officer\Rounds;
use App\Domain\Strategy\Officer\Why;
use App\Domain\Strategy\Said;
use App\Domain\Support\WorkTurns;
use App\Jobs\Strategy\TakeATurn;
use App\Models\StrategyCompany;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\WorkTurn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\OfficerWorld;
use Tests\TestCase;

/** The officer puts on record what is due, does one piece after the other, and says only what happened. */
final class DayOfTheOfficerTest extends TestCase
{
    use OfficerWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOfficer();
    }

    #[Test]
    public function what_is_due_is_done_by_its_day_its_weight_and_what_it_spends(): void
    {
        $this->piece('strategy.look.discovery', queue: 'research');
        $this->piece('strategy.guard.follow');
        $this->piece('strategy.chances.look');
        $this->piece('strategy.rivals.think', slot: '2027-05-31');
        $this->piece('strategy.know.books', queue: 'research');

        $this->tick();
        $this->tick();

        $this->assertSame(['strategy.rivals.think', 'strategy.guard.follow', 'strategy.know.books', 'strategy.chances.look', 'strategy.look.discovery'], $this->worked);
        $this->assertSame(['done'], array_values(array_unique($this->states())));
        $this->assertSame(1, $this->unattended($this->ours, fn (): int => StrategyOfficerRun::query()->count()));
    }

    #[Test]
    public function one_that_breaks_is_said_to_have_failed_and_the_others_go_on_and_it_is_tried_three_times(): void
    {
        $this->piece('strategy.guard.look', static fn () => throw new RuntimeException('a figure of the company'));
        $this->piece('strategy.know.assets', static fn (): TurnTold => new TurnTold(TurnTold::PARTLY, [], [Said::of('strategy_cso.turn.no_time')]));
        $this->piece('strategy.chances.look', static fn (): TurnTold => new TurnTold(TurnTold::REFUSED, [], [Said::of('strategy_cso.turn.quiet')]));

        $this->tick();
        $this->assertSame(['strategy.guard.look' => 'failed', 'strategy.know.assets' => 'partly', 'strategy.chances.look' => 'refused'], $this->states());
        $this->tick();
        $this->assertCount(3, $this->worked);

        foreach ([1, 2, 3] as $ignored) {
            $this->travel(11)->minutes();
            $this->tick();
        }

        $this->assertSame(3, count(array_keys($this->worked, 'strategy.guard.look')));
        $steps = $this->callAs($this->insider, 'GET', $this->officer())->assertOk()->json('data.today.steps');
        $this->assertSame([Why::BROKE, null], [$this->step('strategy.guard.look')->why, $this->step('strategy.chances.look')->why]);
        $this->assertStringNotContainsString('a figure of the company', json_encode($steps, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function only_one_piece_is_done_for_a_company_at_a_time(): void
    {
        $this->piece('strategy.guard.look', function (): TurnTold {
            // Another worker comes while this one is at it.
            $this->assertNull(app(Rounds::class)->work((int) $this->ours->id, 'strategy.chances.look', '2027-06-01'));
            $this->assertNull(app(Rounds::class)->plan((int) $this->ours->id));

            return new TurnTold(TurnTold::DONE);
        });
        $this->piece('strategy.chances.look');
        $this->tick();

        $this->assertSame(['strategy.guard.look', 'strategy.chances.look'], $this->worked);
    }

    #[Test]
    public function a_worker_that_dies_loses_nothing_and_does_nothing_twice(): void
    {
        Queue::fake();
        $this->piece('strategy.guard.look');
        $this->piece('strategy.chances.look');
        $this->tick();
        $turns = app(WorkTurns::class);
        $company = Book::ofEntity($this->ours);

        // It died after the work was written and before the step was.
        $turns->finish($turns->claim('strategy.guard.look', $company, '2027-06-01'), (new TurnTold(TurnTold::DONE, [Said::of('strategy_cso.turn.reminded')]))->toKept());
        $this->unattended($this->ours, fn () => StrategyOfficerStep::query()->where('part', 'strategy.guard.look')->update(['state' => 'at_work', 'begun_at' => now(), 'takes' => 1]));
        // Nobody else begins as long as it could still be there.
        $this->assertNull(app(Rounds::class)->plan((int) $this->ours->id));
        $this->travel(31)->minutes();
        $this->assertSame('strategy.chances.look', app(Rounds::class)->plan((int) $this->ours->id)?->part);
        $this->assertSame(['done', 'strategy_cso.turn.reminded'], [$this->step('strategy.guard.look')->state, $this->step('strategy.guard.look')->did[0]['key']]);

        // And one that died in the middle is owed again.
        $turns->claim('strategy.chances.look', $company, '2027-06-01');
        $this->unattended($this->ours, fn () => StrategyOfficerStep::query()->where('part', 'strategy.chances.look')->update(['state' => 'at_work', 'begun_at' => now(), 'takes' => 1]));
        (new TakeATurn((int) $this->ours->id, 'strategy.chances.look', '2027-06-01'))->failed(null);
        $this->assertSame(['failed', Why::DID_NOT_FINISH], [$this->step('strategy.chances.look')->state, $this->step('strategy.chances.look')->why]);
        $this->travel(11)->minutes();
        $this->assertSame('strategy.chances.look', app(Rounds::class)->plan((int) $this->ours->id)?->part);
        $this->assertSame([], $this->worked);
    }

    #[Test]
    public function a_day_ends_with_the_day_of_the_company_and_what_waits_goes_on_in_the_next(): void
    {
        $this->mandate(['duties' => ['opportunity_discovery' => 'asks']]);
        $this->piece('strategy.guard.look', slot: static fn ($now): string => $now->toDateString());
        $this->piece('strategy.chances.look', slot: '2027-06-01');
        $this->tick();
        // Three hours ahead of the server the next day has begun.
        $this->travelTo('2027-06-01 21:30:00');
        $this->tick();

        $runs = $this->callAs($this->insider, 'GET', $this->officer('runs'))->assertOk()->json('data');
        $this->assertSame([['2027-06-02', 'open', ['done' => 1, 'waits_for_a_yes' => 1]], ['2027-06-01', 'ended', ['done' => 1]]], array_map(static function (array $run): array {
            ksort($run['steps_by_state']);

            return [$run['on_day'], $run['state'], $run['steps_by_state']];
        }, $runs));
    }

    #[Test]
    public function the_same_work_for_an_earlier_slot_makes_room_for_the_newer_one(): void
    {
        $this->mandate(['duties' => ['opportunity_discovery' => 'asks']]);
        $this->piece('strategy.chances.look', slot: static fn ($now): string => $now->toDateString());
        $this->tick();
        $this->travel(1)->days();
        $this->tick();

        $this->assertSame([['2027-06-01', 'left_out', Why::A_NEWER_ONE], ['2027-06-02', 'waits_for_a_yes', null]], $this->unattended($this->ours, fn (): array => StrategyOfficerStep::query()->orderBy('slot')->get()
            ->map(static fn (StrategyOfficerStep $one): array => [$one->slot, $one->state, $one->why])->all()));
    }

    #[Test]
    public function a_limit_of_the_day_leaves_the_rest_for_tomorrow_and_says_so(): void
    {
        $this->mandate(['limits' => ['steps_a_day' => 10]]);

        foreach (range(1, 11) as $one) {
            $this->piece('strategy.test.p'.$one, slot: '2027-06-01');
        }

        $this->tick();
        $this->assertSame([10, 'steps_a_day'], [count($this->worked), $this->limit()]);
        $this->travel(1)->days();
        $this->tick();
        $this->assertCount(11, $this->worked);
    }

    #[Test]
    public function a_pause_holds_at_once_for_what_waits_in_the_queue_and_for_what_is_being_done(): void
    {
        $this->piece('strategy.guard.look', function (Turn $turn): TurnTold {
            if (count($this->worked) === 1) {
                $this->assertTrue($turn->hasTimeLeft());
                $this->assertSame([], app(Pausing::class)->pause((int) $this->ours->id, null, 'Too much at once', $this->insider));
                $this->assertFalse($turn->hasTimeLeft());

                return new TurnTold(TurnTold::PARTLY);
            }

            return new TurnTold(TurnTold::DONE);
        });
        $this->piece('strategy.chances.look');
        $this->tick();

        $this->assertSame(['strategy.guard.look'], $this->worked);
        $this->assertSame([['strategy.guard.look' => 'waiting', 'strategy.chances.look' => 'waiting'], Why::PAUSED], [$this->states(), $this->step('strategy.guard.look')->why]);
        $this->assertNull(app(Rounds::class)->work((int) $this->ours->id, 'strategy.chances.look', '2027-06-01'));
        $this->callAs($this->insider, 'GET', $this->officer())->assertJsonPath('data.state', 'paused')->assertJsonPath('data.pause.because', 'Too much at once');

        $this->callAs($this->insider, 'POST', $this->officer('resume'))->assertOk()->assertJsonPath('data.pause', null);
        $this->travel(11)->minutes();
        $this->tick();
        $this->assertSame(['done'], array_values(array_unique($this->states())));
        $this->assertSame([2, 1], [count(array_keys($this->worked, 'strategy.guard.look')), count(array_keys($this->worked, 'strategy.chances.look'))]);
    }

    #[Test]
    public function a_pause_with_a_day_ends_by_itself_after_that_day_of_the_company(): void
    {
        $this->piece('strategy.guard.look', slot: static fn ($now): string => $now->toDateString());
        $this->callAs($this->insider, 'POST', $this->officer('pause'), ['until' => '2027-05-31'])->assertUnprocessable()->assertJsonPath('problems', ['until_is_past']);
        $this->callAs($this->insider, 'POST', $this->officer('pause'), ['until' => '2027-06-02'])->assertOk()->assertJsonPath('data.pause.until', '2027-06-02');
        $this->travelTo('2027-06-02 20:50:00');
        $this->tick();
        $this->assertSame([], $this->worked);
        $this->travelTo('2027-06-02 21:10:00');
        $this->tick();
        $this->assertSame(['strategy.guard.look'], $this->worked);
        $this->assertFalse($this->unattended($this->ours, fn (): bool => StrategyCompany::query()->sole()->is_paused));
    }

    #[Test]
    public function a_rest_is_made_longer_without_a_password_and_never_shorter(): void
    {
        $until = fn (?string $day) => $this->callAs($this->insider, 'POST', $this->officer('pause'), $day === null ? [] : ['until' => $day]);
        $until('2027-06-10')->assertOk()->assertJsonPath('data.may.pause', true);
        $until('2027-06-09')->assertUnprocessable()->assertJsonPath('problems', ['rests_longer_already']);
        $until('2027-06-10')->assertOk();
        $until('2027-06-12')->assertOk()->assertJsonPath('data.pause.until', '2027-06-12');
        // Without an end it rests until a person lets it go on: no day may take the place of that.
        $until(null)->assertOk()->assertJsonPath('data.pause.until', null)->assertJsonPath('data.may.pause', false);
        $until('2027-12-31')->assertUnprocessable()->assertJsonPath('problems', ['rests_longer_already']);
        $this->assertNull($this->unattended($this->ours, fn () => StrategyCompany::query()->sole()->paused_until));

        $this->callAs($this->insider, 'POST', $this->officer('resume'))->assertOk();
        $until('2027-06-03')->assertOk()->assertJsonPath('data.pause.until', '2027-06-03');
        // One whose day has come rests no longer, so a new one may be as short as somebody likes.
        $this->travelTo('2027-06-04 09:00:00');
        $until('2027-06-04')->assertOk()->assertJsonPath('data.pause.until', '2027-06-04');
    }

    #[Test]
    public function whoever_may_not_see_every_figure_is_told_that_a_piece_was_done_and_not_what_it_came_to(): void
    {
        $this->piece('strategy.guard.look', static fn (): TurnTold => new TurnTold(TurnTold::DONE, [Said::of('strategy_cso.turn.reminded')], counts: ['news' => 7]));
        $this->tick();
        $all = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::STRATEGY_VIEW_SOURCES, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_EXPENSES], [$this->books['ours']->id]));

        $seen = $this->callAs($this->insider, 'GET', $this->officer())->json('data.today.steps.0');
        $this->assertSame([null, true, 'done'], [$seen['came_to'], $seen['withheld'], $seen['state']['key']]);
        $this->assertSame('strategy_cso.turn.reminded', $this->callAs($all, 'GET', $this->officer())->json('data.today.steps.0.came_to.did.0.key'));
        // How much it counted is told to nobody here.
        $this->assertStringNotContainsString('news', $this->callAs($all, 'GET', $this->officer())->content());
    }

    #[Test]
    public function what_waits_in_the_queue_does_nothing_once_the_center_is_off(): void
    {
        Queue::fake();
        $this->piece('strategy.guard.look');
        $this->tick();
        Queue::assertPushed(TakeATurn::class, 1);
        $this->turnFor($this->ours, false);
        $this->assertNull(app(Rounds::class)->work((int) $this->ours->id, 'strategy.guard.look', '2027-06-01'));
        $this->assertSame([[], 0], [$this->worked, WorkTurn::query()->withoutGlobalScopes()->count()]);
    }

    #[Test]
    public function only_the_time_spent_at_a_piece_counts_and_what_was_paused_goes_on_the_day_it_is_let(): void
    {
        $this->piece('strategy.guard.look', function (): TurnTold {
            if (count($this->worked) > 1) {
                return new TurnTold(TurnTold::DONE);
            }

            $this->travel(4)->minutes();
            app(Pausing::class)->pause((int) $this->ours->id, null, 'We look at it first.', $this->insider);

            return new TurnTold(TurnTold::PARTLY);
        }, slot: '2027-06-01');
        $this->tick();
        $used = fn (): array => $this->callAs($this->insider, 'GET', $this->officer())->json('data.today.used');
        $this->assertSame(['steps' => 1, 'minutes' => 4], $used());
        $this->assertSame([StrategyOfficerStep::WAITING, null], [$this->step('strategy.guard.look')->state, $this->step('strategy.guard.look')->begun_at]);

        $this->travelTo('2027-06-03 05:00:00');
        $this->callAs($this->insider, 'POST', $this->officer('resume'))->assertOk();
        $this->assertSame(['steps' => 1, 'minutes' => 4], $used(), 'The days in between are no work.');
        $this->tick();
        $this->assertSame([['strategy.guard.look' => StrategyOfficerStep::DONE], null], [$this->states(), $this->limit()]);
        $this->assertSame(['steps' => 1, 'minutes' => 0], $used());
    }

    #[Test]
    public function each_time_a_piece_is_begun_counts_towards_the_most_of_a_day(): void
    {
        $this->mandate(['limits' => ['steps_a_day' => 10]]);

        foreach (range(1, 9) as $one) {
            $this->piece('strategy.test.p'.$one, static fn () => throw new RuntimeException('It broke.'));
        }

        foreach (range(1, 4) as $round) {
            $this->tick();
            $this->travel(11)->minutes();
        }

        $this->assertSame([10, 'steps_a_day'], [count($this->worked), $this->limit()]);
    }

    #[Test]
    public function what_a_change_made_due_is_tried_three_times_like_the_rest(): void
    {
        $this->piece('strategy.test.again', static fn () => throw new RuntimeException('It broke.'), slot: static fn (): ?string => null);
        TakeATurn::go((int) $this->ours->id, app(Rounds::class)->afterAChange((int) $this->ours->id, 'strategy.test.again'));

        foreach (range(1, 4) as $round) {
            $this->travel(11)->minutes();
            $this->tick();
        }

        $this->assertSame([3, StrategyOfficerStep::FAILED], [count($this->worked), $this->step('strategy.test.again')->state]);
        $this->assertNull(app(Rounds::class)->afterAChange((int) $this->ours->id, 'strategy.test.nobody_does_this'));
    }

    private function limit(): ?string
    {
        $said = $this->callAs($this->insider, 'GET', $this->officer())->json('data.limit_reached.key');

        return $said === null ? null : substr((string) $said, strlen('strategy_cso.limits_reached.'));
    }

    private function step(string $part): StrategyOfficerStep
    {
        return $this->unattended($this->ours, static fn (): StrategyOfficerStep => StrategyOfficerStep::query()->where('part', $part)->sole());
    }
}
