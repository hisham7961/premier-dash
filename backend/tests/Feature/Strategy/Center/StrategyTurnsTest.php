<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Said;
use App\Domain\Support\WorkTurns;
use App\Jobs\Strategy\TakeATurn;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\StrategyParty;
use App\Models\SyncRun;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

final class StrategyTurnsTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    /** The parts of the center that are built take turns too, and have tests of their own. */
    private const MADE_HERE = 'strategy.test.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->travelTo('2027-06-01 09:00:00');
    }

    #[Test]
    public function each_company_that_is_on_gets_its_turn_on_the_queue_its_part_asks_for_and_a_paused_one_none(): void
    {
        Queue::fake();
        $this->part('strategy.test.brief', fn () => new TurnTold(TurnTold::DONE), queue: 'research');
        $this->part('strategy.test.quiet', fn () => new TurnTold(TurnTold::DONE), slot: null);
        $this->turnFor($this->twoBooks, false);
        $this->unattended($this->theirs, fn () => StrategyCompany::query()->where('legal_entity_id', $this->theirs->id)->update(['is_paused' => true, 'paused_at' => now()]));

        $this->artisan('premier:strategy-turns')->assertSuccessful();

        $this->assertEqualsCanonicalizing([
            [(int) $this->ours->id, 'strategy.test.brief', '2027-06-01', 'research'],
            [(int) $this->ownBooks->id, 'strategy.test.brief', '2027-06-01', 'research'],
            [(int) $this->planned->id, 'strategy.test.brief', '2027-06-01', 'research'],
        ], Queue::pushed(TakeATurn::class)->filter(static fn (TakeATurn $job): bool => str_starts_with($job->name, self::MADE_HERE))->map(static fn (TakeATurn $job): array => [$job->entityId, $job->name, $job->slot, $job->queue])->values()->all());
    }

    #[Test]
    public function while_the_center_is_off_nothing_is_queued_and_a_turn_that_waits_does_nothing(): void
    {
        Queue::fake();
        $taken = 0;
        $this->part('strategy.test.brief', function () use (&$taken): TurnTold {
            $taken++;

            return new TurnTold(TurnTold::DONE);
        });
        $this->turnTheCenter(false);

        $this->artisan('premier:strategy-turns')->assertSuccessful();
        Queue::assertNothingPushed();
        $this->assertNull($this->take('strategy.test.brief'));
        $this->assertSame([0, 0], [$taken, WorkTurn::query()->withoutGlobalScopes()->count()]);
    }

    /** It works as nobody, inside one company, and finds nothing of another whatever it asks for. */
    #[Test]
    public function a_turn_reaches_its_own_company_and_no_other_and_is_taken_once(): void
    {
        $this->unattended($this->theirs, fn () => StrategyParty::query()->create(['legal_entity_id' => $this->theirs->id, 'name' => 'Theirs', 'found_by' => 'rivals', 'aliases' => [], 'identifiers' => [], 'markets' => [], 'needs' => [], 'confidence' => ['level' => 'low', 'because' => []]]));
        $saw = [];
        $this->part('strategy.test.brief', function (Turn $turn) use (&$saw): TurnTold {
            $saw[] = [app(LegalEntityContext::class)->user(), LegalEntity::query()->pluck('id')->all(), app(CompanyContext::class)->ids(), StrategyParty::query()->count(), $turn->attempt];

            return new TurnTold(TurnTold::DONE, [Said::of('strategy_core.party.confirmed')], counts: ['read' => 3]);
        });

        $turn = $this->take('strategy.test.brief');
        $this->assertNull($this->take('strategy.test.brief'));

        $this->assertSame([[null, [$this->ours->id], [$this->books['ours']->id], 0, 1]], $saw);
        $this->assertSame([WorkTurn::FINISHED, 3, 'done'], [$turn->state, $turn->came_to['counts']['read'], $turn->came_to['state']]);
        $this->assertSame([], $this->due());
    }

    #[Test]
    public function a_turn_that_is_handed_the_company_of_another_owner_gets_no_figure_of_it(): void
    {
        foreach (['ours' => '100.000', 'theirs' => '9999.000'] as $whose => $amount) {
            $this->mirror($whose)->invoice('S/1', '2027-05-04', ['untaxed' => $amount]);
        }

        $may = DateRange::of('2027-05-01', '2027-05-31');
        $said = [];
        $this->part('strategy.test.brief', function () use ($may, &$said): TurnTold {
            $figures = app(CompanyFigures::class);

            foreach (['ours' => $this->ours, 'theirs' => $this->theirs] as $whose => $company) {
                $said[$whose] = [
                    $figures->metric($company, 'net_invoiced_sales', $may)->metric->decimal(),
                    $figures->ask($company, ['metrics' => ['invoiced_revenue']], $may)->totals['invoiced_revenue']->decimal(),
                    ...array_map(static fn (array $one): ?string => $one['result']->totals['invoiced_revenue']->decimal(), $figures->askEach($company, ['metrics' => ['invoiced_revenue']], $may)),
                    count($figures->series($company, 'net_invoiced_sales', 'month', $may)),
                ];
            }

            return new TurnTold(TurnTold::DONE);
        });

        $this->take('strategy.test.brief');
        $this->assertSame(['ours' => ['100.000', '100.000', '100.000', 1], 'theirs' => [null, null, null, 0]], $said);
    }

    /** Told inside a transaction somebody else opened, they hear of it when that is over and its scope is gone. */
    #[Test]
    public function whoever_hears_of_a_change_hears_it_inside_the_company_and_as_nobody_wherever_it_was_told(): void
    {
        $heard = [];
        $this->app->instance('a listener', new class(function () use (&$heard): void {
            $heard[] = [app(LegalEntityContext::class)->ids(), app(LegalEntityContext::class)->user(), app(CompanyContext::class)->ids()];
        }) implements HearsOfAChange
        {

            public function __construct(private Closure $hears) {}

            public function changed(LegalEntity $company, Change $change): void
            {
                ($this->hears)();
            }
        });
        $this->app->tag('a listener', HearsOfAChange::class);
        $tell = fn () => app(Changes::class)->tell($this->ours, new Change(Change::PROFILE, now()->toDateTimeImmutable()));

        $this->unattended($this->ours, $tell);
        DB::transaction(fn () => $this->unattended($this->ours, $tell));
        $this->readingAs($this->insider, $tell);

        $this->assertSame(array_fill(0, 3, [[(int) $this->ours->id], null, [(int) $this->books['ours']->id]]), $heard);
    }

    #[Test]
    public function one_that_was_refused_or_failed_is_tried_again_later_and_three_times_at_most(): void
    {
        $this->part('strategy.test.refused', fn () => new TurnTold(TurnTold::REFUSED, couldNot: [Said::of('strategy_core.figures.only_now')]));
        $this->part('strategy.test.broken', fn () => throw new RuntimeException('Out of order'));

        $this->assertSame([WorkTurn::REFUSED, 'strategy_core.figures.only_now'], [$this->take('strategy.test.refused')->state, $this->rowOf('strategy.test.refused')->why]);

        foreach (range(1, 3) as $time) {
            try {
                $this->take('strategy.test.broken');
                $this->fail('A turn that broke was reported as if it had not.');
            } catch (RuntimeException) {
                $this->assertSame([WorkTurn::FAILED, $time], [$this->rowOf('strategy.test.broken')->state, $this->rowOf('strategy.test.broken')->takes]);
            }

            $this->assertNull($this->take('strategy.test.broken'));
            $this->travel(11)->minutes();
        }

        $this->assertSame(['strategy.test.refused'], $this->due());
    }

    #[Test]
    public function a_turn_whose_worker_was_killed_for_the_third_time_is_over_and_on_record_as_failed(): void
    {
        $this->part('strategy.test.brief', fn () => new TurnTold(TurnTold::DONE));

        foreach (range(1, 3) as $time) {
            $this->assertSame($time, app(WorkTurns::class)->claim('strategy.test.brief', Book::ofEntity($this->ours), '2027-06-01')->takes);
            $this->travel(31)->minutes();
        }

        $this->assertNull($this->take('strategy.test.brief'));
        $this->assertSame([WorkTurn::FAILED, 'it_did_not_finish'], [$this->rowOf('strategy.test.brief')->state, $this->rowOf('strategy.test.brief')->why]);
        $this->assertSame([], app(Turns::class)->due($this->ours));
    }

    #[Test]
    public function the_parts_hear_once_an_hour_at_most_that_the_mirror_read_something_new(): void
    {
        $told = [];
        $this->listener($told);
        $command = fn () => $this->artisan('premier:strategy-turns')->assertSuccessful();

        $command();
        $this->assertSame([], $told);

        $this->synced('2027-06-01 08:50:00');
        $command();
        $command();
        $this->assertSame([[(int) $this->ours->id, '2027-06-01T08:50:00']], $told);

        $this->synced('2027-06-01 09:05:00');
        $this->travel(20)->minutes();
        $command();
        $this->assertCount(1, $told);

        $this->travel(45)->minutes();
        $command();
        $command();
        $this->assertSame('2027-06-01T09:05:00', $told[1][1]);
        $this->assertCount(2, $told);
    }

    private function take(string $name): ?WorkTurn
    {
        return app(Turns::class)->take((int) $this->ours->id, $name, '2027-06-01');
    }

    private function rowOf(string $name): WorkTurn
    {
        return $this->unattended($this->ours, fn () => WorkTurn::query()->where('what', $name)->sole());
    }

    private function part(string $name, Closure $work, ?string $slot = '2027-06-01', string $queue = 'strategy'): void
    {
        $this->app->instance($name, new class($name, $work, $slot, $queue) implements TakesATurn
        {
            public function __construct(private string $name, private Closure $work, private ?string $slot, private string $queue) {}

            public function name(): string
            {
                return $this->name;
            }

            public function queue(): string
            {
                return $this->queue;
            }

            public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
            {
                return $this->slot;
            }

            public function take(Turn $turn): TurnTold
            {
                return ($this->work)($turn);
            }
        });
        $this->app->tag($name, TakesATurn::class);
    }

    /**
     * What our own company heard. The other one in the same account hears of it as well.
     *
     * @param  list<array{int, string}>  $told
     */
    private function listener(array &$told): void
    {
        $this->app->instance('a listener', new class(function (array $one) use (&$told): void {
            $this->assertContains($one[0], [(int) $this->ours->id, (int) $this->twoBooks->id], 'A company was told of an account that is not its own.');

            if ($one[0] === (int) $this->ours->id) {
                $told[] = $one;
            }
        }) implements HearsOfAChange
        {

            public function __construct(private Closure $hears) {}

            public function changed(LegalEntity $company, Change $change): void
            {
                ($this->hears)([(int) $company->id, $change->at->format('Y-m-d\TH:i:s')]);
            }
        });
        $this->app->tag('a listener', HearsOfAChange::class);
    }

    private function synced(string $at): void
    {
        SyncRun::query()->forceCreate(['odoo_connection_id' => $this->books['ours']->odoo_connection_id, 'mode' => 'incremental', 'status' => 'succeeded', 'finished_at' => $at]);
    }

    /** @return list<string> the parts of this test that are due */
    private function due(): array
    {
        $names = $this->unattended($this->ours, fn (): array => array_map(static fn (array $one): string => $one['part']->name(), app(Turns::class)->due($this->ours)));

        return array_values(array_filter($names, static fn (string $name): bool => str_starts_with($name, self::MADE_HERE)));
    }
}
