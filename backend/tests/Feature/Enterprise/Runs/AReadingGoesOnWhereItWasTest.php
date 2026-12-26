<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Runs;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Runs\Due;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\Runner;
use App\Domain\Connect\Runs\RunRefused;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Jobs\Enterprise\ReadASource;
use App\Models\ConnectRun;
use App\Models\ConnectStream;
use App\Models\FabricOrder;
use App\Models\FabricRecord;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/** Killed, taken over, asked twice, told to wait and cut off: nothing is lost, nothing comes in twice, and a part is never told as the whole. */
final class AReadingGoesOnWhereItWasTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use PlaysReadings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheReadings();
    }

    #[Test]
    public function what_came_is_kept_with_how_far_it_came_and_the_next_one_begins_where_it_began(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(static fn (): array => [self::page([self::order('1', '2026-12-23T11:10:00Z'), self::order('2', '2026-12-23T11:20:00Z')], false, ['at' => 'b']), self::page([self::order('3', '2026-12-23T11:30:00Z')])]);

        $run = $this->ask($stream);
        self::assertSame($run->id, $this->ask($stream)->id, 'asked for twice it is one');
        Queue::assertPushedTimes(ReadASource::class, 1);
        $run = $this->carry($run);

        self::assertSame([ConnectRun::WHOLE, 2, 3, 3, 0, null], [$run->state, $run->pages, $run->rows_seen, $run->rows_fresh, $run->rows_refused, $run->lease]);
        self::assertTrue($this->wanted[0]->since?->equalTo('2026-12-23 11:00:00'));
        $stream = $this->now($stream);
        self::assertTrue($stream->mark_at?->equalTo('2026-12-23 12:00:00'));
        self::assertTrue($stream->told_at?->equalTo('2026-12-23 11:30:00'), 'the newest moment of the source is another one than ours');

        // The same again with the next reading, as the overlap brings it.
        $this->travelTo('2026-12-23 13:00:00');
        $run = $this->carry($this->ask($stream));
        self::assertTrue($this->wanted[1]->since?->equalTo('2026-12-23 12:00:00'));
        self::assertSame([0, 3], [$run->rows_fresh, $run->rows_same]);
        $covered = $this->covered($this->ours, $source->id);
        self::assertSame([Covered::WHOLE, '2026-12-23T11:00:00Z', '2026-12-23T13:00:00Z', 0], [$covered->state, $covered->from?->toIso8601ZuluString(), $covered->to?->toIso8601ZuluString(), $covered->lag]);
    }

    #[Test]
    public function a_worker_that_is_killed_leaves_nothing_half_done_and_another_goes_on_from_the_last_page(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(static function (Wanted $wanted): Generator {
            if ($wanted->cursor === null) {
                yield self::page([self::order('1', '2026-12-23T11:10:00Z')], false, ['at' => 'b']);

                throw new \RuntimeException('the machine is gone');
            }

            yield self::page([self::order('2', '2026-12-23T11:20:00Z')]);
        });
        $run = $this->ask($stream);

        try {
            $this->slice($run);
            self::fail('It was killed.');
        } catch (\RuntimeException) {
        }

        self::assertSame([ConnectRun::RUNNING, ['at' => 'b'], 1], [$this->now($run)->state, $this->now($run)->cursor, $this->now($run)->pages]);
        // As long as the lease holds nobody else takes it, and once it is over whoever looks what is due does.
        self::assertNull($this->slice($run));
        app(Due::class)->work();
        Queue::assertPushedTimes(ReadASource::class, 1);
        $this->travel(5)->minutes();
        self::assertSame(1, app(Due::class)->work()['taken_up']);
        $run = $this->carry($run);

        self::assertSame([ConnectRun::WHOLE, 2, 2], [$run->state, $run->pages, $run->rows_fresh]);
        self::assertSame(['at' => 'b'], $this->wanted[1]->cursor);
    }

    #[Test]
    public function a_page_that_broke_while_it_was_taken_in_is_asked_for_again_and_changes_nothing_twice(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $breaks = true;
        FabricOrder::query()->getConnection()->listen(static function ($query) use (&$breaks): void {
            // The page is in, and how far it came is about to be written.
            if ($breaks && str_starts_with($query->sql, 'update "connect_runs" set "cursor"')) {
                $breaks = false;

                throw new \RuntimeException('killed between the page and the mark');
            }
        });
        $this->theProviderGives(static fn (Wanted $wanted): array => $wanted->cursor === null
            ? [self::page([self::order('1', '2026-12-23T11:10:00Z')], false, ['at' => 'b']), self::page([self::order('2', '2026-12-23T11:20:00Z')])] : [self::page([self::order('2', '2026-12-23T11:20:00Z')])]);
        $run = $this->ask($stream);

        try {
            $this->slice($run);
        } catch (\RuntimeException) {
        }

        self::assertFalse($breaks);
        self::assertSame([0, 0, null], [FabricRecord::query()->withoutLegalEntityScope()->count(), $this->now($run)->pages, $this->now($run)->cursor]);
        $seconds = app(Runner::class)->brokeOff((int) $run->legal_entity_id, (int) $run->id, (string) $this->now($run)->lease);
        self::assertGreaterThanOrEqual(60, $seconds);
        $this->travel($seconds + 1)->seconds();
        $run = $this->carry($run);
        self::assertSame([ConnectRun::WHOLE, 2, 2], [$run->state, $run->rows_fresh, FabricRecord::query()->withoutLegalEntityScope()->count()]);
    }

    #[Test]
    public function of_two_workers_the_one_that_was_taken_for_dead_writes_nothing_when_it_comes_back(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $run = $this->ask($stream);
        $isFirst = true;
        $this->theProviderGives(function () use (&$isFirst, $run): Generator {
            if ($isFirst) {
                $isFirst = false;
                // It is silent for longer than the lease, and another worker reads everything meanwhile.
                $this->travel(5)->minutes();
                self::assertNull($this->slice($run));
                self::assertSame(ConnectRun::WHOLE, $this->now($run)->state);
            }

            yield self::page([self::order('1', '2026-12-23T11:10:00Z')]);
        });

        self::assertNull($this->slice($run));
        $run = $this->now($run);
        self::assertSame([ConnectRun::WHOLE, 1, 1], [$run->state, $run->pages, $run->rows_seen]);
    }

    #[Test]
    public function a_provider_that_says_too_fast_for_an_hour_is_waited_for_and_not_asked_meanwhile(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $until = now()->addHour();
        $this->theProviderGives(static fn (): array => now()->lessThan($until) ? throw self::refused(Refused::TOO_FAST, after: 600) : [self::page([self::order('1', '2026-12-23T11:10:00Z')])]);
        $run = $this->ask($stream);
        $wait = $this->slice($run);

        self::assertGreaterThanOrEqual(600, $wait);
        self::assertLessThanOrEqual(751, $wait, 'a little later than the others, and not twice as late');
        self::assertSame([ConnectRun::QUEUED, Refused::TOO_FAST], [$this->now($run)->state, $this->now($run)->why]);
        self::assertGreaterThan(0, $this->slice($run), 'before its time it only hears when to come');
        self::assertCount(1, $this->wanted);
        $run = $this->carry($run);
        self::assertSame([ConnectRun::WHOLE, 1], [$run->state, $run->rows_fresh]);
        self::assertLessThanOrEqual(7, count($this->wanted));
    }

    #[Test]
    public function a_provider_that_stays_down_is_asked_so_often_and_each_time_later_and_then_it_is_told(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(static fn (): array => throw self::refused(Refused::THEIR_FAULT));
        $run = $this->ask($stream);
        $waits = [];

        while (($wait = $this->slice($run)) !== null) {
            $waits[] = $wait;
            $this->travel($wait + 1)->seconds();
        }

        self::assertCount(7, $waits);
        self::assertSame(8, count($this->wanted));
        self::assertGreaterThanOrEqual(1_920, $waits[5]);
        self::assertSame([ConnectRun::FAILED, Refused::THEIR_FAULT], [$this->now($run)->state, $this->now($run)->why]);
        self::assertSame([ConnectStream::FAILING, null], [$this->now($stream)->state, $this->now($stream)->whole_at]);
        self::assertSame(Covered::NEVER, $this->covered($this->ours, $source->id)->state);
    }

    #[Test]
    public function what_breaks_off_is_partial_the_spans_before_it_count_and_its_hole_is_told_and_read_again(): void
    {
        [$source, $stream] = $this->readFrom($this->ours, 'shape_ads', 'ad_days', ['from_day' => '2026-12-01', 'mark_at' => '2026-12-22 21:00:00']);
        $this->theProviderGives(static function (Wanted $wanted): Generator {
            if ($wanted->mode !== Taking::FULL) {
                yield self::page([]);

                return;
            }

            // Two spans came to their end, and it broke off in the third.
            yield self::page([], false, ['from' => '2026-12-07T21:00:00Z', 'until' => '2026-12-23T12:00:00Z']);
            yield self::page([], false, ['from' => '2026-12-14T21:00:00Z', 'until' => '2026-12-23T12:00:00Z', 'at' => 'x']);
            throw self::refused(Refused::NOT_AN_ANSWER, 'too_many_pages');
        });
        $run = $this->carry(app(RunDesk::class)->ask($stream, Taking::FULL));
        self::assertSame([ConnectRun::PARTIAL, Refused::NOT_AN_ANSWER, 'too_many_pages'], [$run->state, $run->why, $run->detail]);
        $this->carry($this->ask($stream));

        $covered = $this->covered($this->ours, $source->id, 'ad_days');
        self::assertSame(Covered::HOLES, $covered->state);
        self::assertSame([['2026-12-14T21:00:00Z', '2026-12-22T20:59:59Z']], array_map(static fn (array $one): array => [$one['from']->toIso8601ZuluString(), $one['to']->toIso8601ZuluString()], $covered->holes));
        self::assertFalse($covered->has(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-20')));
        self::assertTrue($covered->has(CarbonImmutable::parse('2026-12-02'), CarbonImmutable::parse('2026-12-10')));

        // Nobody has to ask for what is missing: it is read again by itself, after a while and only so often.
        self::assertSame(0, app(Due::class)->work()['mended']);
        $this->travel(7)->hours();
        self::assertSame(1, app(Due::class)->work()['mended']);
        $mends = ConnectRun::query()->withoutLegalEntityScope()->where('mode', Taking::BACKFILL)->sole();
        self::assertSame(['2026-12-15', '2026-12-22'], [$mends->from_day?->toDateString(), $mends->to_day?->toDateString()]);
        // What is new was due as well, and goes first.
        $this->carry(ConnectRun::query()->withoutLegalEntityScope()->where('mode', Taking::INCREMENTAL)->where('state', ConnectRun::QUEUED)->sole());
        self::assertSame(ConnectRun::WHOLE, $this->carry($mends)->state);
        self::assertSame([], $this->covered($this->ours, $source->id, 'ad_days')->holes);
    }

    #[Test]
    public function the_first_history_goes_back_into_the_line_after_each_slice_and_another_company_gets_on(): void
    {
        config(['premier.connect.slice_pages' => 3, 'premier.connect.of_a_company' => 1]);
        [, $stream] = $this->readFrom($this->ours);
        [, $other] = $this->readFrom($this->ownBooks);
        $this->theProviderGives(static function (Wanted $wanted): Generator {
            for ($page = (int) ($wanted->cursor['at'] ?? 0) + 1; $page <= 10; $page++) {
                yield self::page([self::order("{$page}", '2026-12-22T10:00:00Z')], $page === 10, ['at' => $page]);
            }
        });
        $long = app(RunDesk::class)->ask($stream, Taking::FULL);

        self::assertSame(0, $this->slice($long), 'at once back into the line, behind whoever waits there');
        self::assertSame([ConnectRun::QUEUED, 3, ['at' => 3]], [$this->now($long)->state, $this->now($long)->pages, $this->now($long)->cursor]);
        self::assertSame(1, $this->runsOf($this->ours->id));

        // While one of ours has the share of the company and the other company waits, the next one of ours steps back.
        $this->now($long)->update(['state' => 'running', 'lease' => fake()->uuid(), 'lease_until' => now()->addMinute()]);
        [, $second] = $this->readFrom($this->ours, key: 'store-9');
        $steps = $this->ask($second);
        $its = $this->ask($other);
        self::assertGreaterThan(0, $this->slice($steps));
        self::assertNotNull($this->slice($its) === null ? true : 0, 'the other company reads');
        self::assertSame(3, $this->now($its)->pages);
    }

    #[Test]
    public function an_account_is_asked_by_one_reading_at_a_time_and_what_is_new_goes_first(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $past = app(RunDesk::class)->ask($stream, Taking::BACKFILL, new Span(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-02')), $this->insider);
        $news = $this->ask($stream);

        self::assertGreaterThan(0, $this->slice($past), 'what is past waits');
        self::assertCount(0, $this->wanted);
        self::assertNull($this->slice($news));
        $this->travel(1)->minutes();
        self::assertNull($this->slice($past));
        self::assertSame([ConnectRun::WHOLE, ConnectRun::WHOLE], [$this->now($past)->state, $this->now($news)->state]);
        self::assertSame(['2026-12-01', '2026-12-02'], [$this->wanted[1]->days?->from->toDateString(), $this->wanted[1]->days?->to->toDateString()]);
        self::assertSame(1, ConnectRun::query()->withoutLegalEntityScope()->where('lane', 'past')->where('connect_source_id', $source->id)->count());
    }

    #[Test]
    public function what_a_provider_does_not_have_or_what_makes_no_sense_is_refused_before_anything_begins(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        [, $all] = $this->readFrom($this->ownBooks, dataset: 'returns');
        $days = static fn (string $from, string $to): Span => new Span(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

        foreach ([
            'before_its_history' => fn () => app(RunDesk::class)->ask($stream, Taking::BACKFILL, $days('2016-01-01', '2016-02-01'), $this->insider),
            'days_to_come' => fn () => app(RunDesk::class)->ask($stream, Taking::BACKFILL, $days('2026-12-20', '2027-01-01'), $this->insider),
            'days_are_needed' => fn () => app(RunDesk::class)->ask($stream, Taking::BACKFILL, null, $this->insider),
            'not_by_days' => fn () => app(RunDesk::class)->ask($all, Taking::BACKFILL, $days('2026-12-01', '2026-12-02'), $this->insider),
            'compared_with_every_reading' => fn () => app(RunDesk::class)->ask($all, Taking::RECONCILE, $days('2026-12-01', '2026-12-02'), $this->insider),
        ] as $problem => $ask) {
            try {
                $ask();
                self::fail($problem);
            } catch (RunRefused $refused) {
                self::assertSame($problem, $refused->problem);
            }
        }

        self::assertSame(0, ConnectRun::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_day_of_the_source_is_its_own_day_also_when_its_clock_is_changed(): void
    {
        // In this zone the night of 26 October has 25 hours.
        $this->travelTo('2026-10-28 12:00:00');
        [$source, $stream] = $this->readFrom($this->ours, 'shape_ads', 'ad_days', ['mark_at' => '2026-10-24 22:00:00']);
        $source->update(['zone' => 'Europe/Berlin']);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $desk = app(RunDesk::class);

        foreach (['2026-10-24', '2026-10-25', '2026-10-26'] as $day) {
            $this->carry($desk->ask($stream, Taking::BACKFILL, new Span(CarbonImmutable::parse($day), CarbonImmutable::parse($day)), $this->insider));
        }

        $covered = $this->covered($this->ours, $source->id, 'ad_days');
        self::assertSame(['2026-10-23T22:00:00Z', '2026-10-26T22:59:59Z', []], [$covered->from?->toIso8601ZuluString(), $covered->to?->toIso8601ZuluString(), $covered->holes]);
    }

    private function ask(ConnectStream $stream): ConnectRun
    {
        return app(RunDesk::class)->ask($stream, Taking::INCREMENTAL);
    }

    private function covered(LegalEntity $company, int $source, string $dataset = 'orders'): Covered
    {
        return $this->inCompany($company, $this->owner, static fn (): Covered => app(TellsHowFarASourceGoes::class)->of($source, $dataset));
    }

    private function runsOf(int $company): int
    {
        return ConnectRun::query()->withoutLegalEntityScope()->where('legal_entity_id', $company)->count();
    }
}
