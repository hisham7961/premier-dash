<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Contracts\MakesAReport;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Runs\AccountState;
use App\Domain\Connect\Runs\Due;
use App\Domain\Connect\Runs\Health;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\Runner;
use App\Domain\Connect\Runs\RunRefused;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Jobs\Enterprise\ReadASource;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricOrder;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/** Several want the same at once, something breaks off, a provider answers half: what a reading keeps through it. */
final class AReadingKeepsItsPlaceAndItsTurnTest extends TestCase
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
    public function what_a_source_told_while_a_replay_was_under_way_stands_and_everything_else_is_corrected(): void
    {
        $first = $this->shopWith([], ['seen_at']);
        $second = ['version' => 2] + $first;
        $second['datasets']['orders']['map']['channel'] = ['is' => 'web'];
        $stream = $this->streamOf($this->sourceOf([1 => $first, 2 => $second]));
        $row = static fn (string $key, string $state, string $total): Row => new Row($key, null, ['number' => "#{$key}", 'placed_at' => CarbonImmutable::parse('2026-12-20T09:00:00Z'), 'state' => $state, 'currency' => 'KWD', 'total' => $total]);
        $this->theProviderGives(static fn (): array => [self::page([$row('1', 'placed', '10.500'), $row('2', 'placed', '4.250')])]);
        ConnectAccount::query()->withoutLegalEntityScope()->update(['manifest_version' => 1]);
        $this->carry($this->ask($stream));
        ConnectAccount::query()->withoutLegalEntityScope()->update(['manifest_version' => 2]);

        $this->travel(10)->minutes();
        $this->theProviderGives(static fn (): array => [self::page([$row('1', 'cancelled', '12.000')])]);
        $replay = $this->ask($stream, Taking::REPLAY, by: true);
        $this->onceTheDatabaseIsAsked('"read_by"', fn () => $this->carry($this->ask($stream)));
        $replay = $this->carry($replay);

        self::assertSame([ConnectRun::WHOLE, 1, 1], [$replay->state, $replay->rows_changed, $replay->rows_older]);
        self::assertSame([['cancelled', '12.000000', null], ['placed', '4.250000', 'web']], FabricOrder::query()->withoutLegalEntityScope()->orderBy('key')->get()->map(static fn (FabricOrder $one): array => array_values($one->only(['state', 'total', 'channel'])))->all());
    }

    #[Test]
    public function a_state_the_source_confirmed_later_is_corrected_by_a_replay_as_well(): void
    {
        $first = $this->shopWith([]);
        $second = ['version' => 2] + $first;
        $second['datasets']['orders']['map']['channel'] = ['is' => 'web'];
        $stream = $this->streamOf($this->sourceOf([1 => $first, 2 => $second]));
        ConnectAccount::query()->withoutLegalEntityScope()->update(['manifest_version' => 1]);
        $moment = '2026-12-23T11:10:00Z';
        $this->theProviderGives(static function () use (&$moment): array {
            return [self::page([self::order('1', $moment)])];
        });
        $this->carry($this->ask($stream));
        $moment = '2026-12-23T11:40:00Z';
        $this->carry($this->ask($stream));
        ConnectAccount::query()->withoutLegalEntityScope()->update(['manifest_version' => 2]);

        self::assertSame([1, 0], [$this->carry($this->ask($stream, Taking::REPLAY, by: true))->rows_changed, $this->carry($this->ask($stream, Taking::REPLAY, by: true))->rows_changed]);
        $order = FabricOrder::query()->withoutLegalEntityScope()->sole();
        self::assertSame(['web', $moment], [$order->channel, $order->seen_at->toIso8601ZuluString()]);
    }

    #[Test]
    public function an_account_is_well_once_each_stream_that_was_chosen_came_to_an_end_and_not_before(): void
    {
        [$source, $orders] = $this->readFrom($this->ours);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $this->carry($this->ask($orders));
        self::assertSame([AccountState::HEALTHY, null, null], $this->health($source));

        // Chosen now, and nothing came yet: nobody can say how it does.
        $returns = $this->streamOf($source, 'returns', ['mark_at' => null, 'on_since' => now()]);
        self::assertSame([AccountState::UNKNOWN, 'never', 'wait'], $this->health($source));

        $this->theProviderGives(static fn (): array => throw self::refused(Refused::NOT_ALLOWED));
        $this->carry($this->ask($returns));
        self::assertSame([AccountState::DEGRADED, 'not_allowed', 'look_at_the_run'], $this->health($source));

        $this->theProviderGives(static fn (): array => [self::page([])]);
        $this->carry($this->ask($returns));
        self::assertSame([AccountState::HEALTHY, null, null], $this->health($source));

        // One that was never read for so long is late, although nothing ever failed.
        $refunds = $this->streamOf($source, 'products', ['mark_at' => null, 'on_since' => now()->subHours(5)]);
        self::assertSame(ConnectStream::NEVER, $refunds->state);
        self::assertSame([AccountState::DEGRADED, 'late', 'read_now'], $this->health($source));
    }

    #[Test]
    public function a_mark_the_provider_does_not_know_any_more_is_replaced_by_reading_everything_once(): void
    {
        $stream = $this->streamOf($this->sourceOf([1 => $this->shopWith(['by' => ['kind' => 'cursor', 'next' => 'next']])]), as: ['mark_at' => null]);
        $knows = ['a'];
        $new = 'a';
        $this->theProviderGives(static function (Wanted $wanted) use (&$knows, &$new): array {
            return $wanted->mode === Taking::FULL || in_array($wanted->cursor['mark'] ?? null, $knows, true) ? [self::page([], true, ['mark' => $new])] : throw self::refused(Refused::GONE);
        });
        $this->carry($this->ask($stream, Taking::FULL));
        self::assertSame(['mark' => 'a'], $this->now($stream)->cursor);

        // By the clock alone.
        $this->travel(2)->days();
        [$knows, $new] = [['b'], 'b'];
        self::assertSame([ConnectRun::FAILED, Refused::GONE], array_values($this->carry($this->ask($stream))->only(['state', 'why'])));
        self::assertSame([null, ConnectStream::FAILING], [$this->now($stream)->cursor, $this->now($stream)->state]);
        $this->travel(2)->hours();
        app(Due::class)->work();
        $this->carry(ConnectRun::query()->withoutLegalEntityScope()->where('mode', Taking::FULL)->latest('id')->firstOrFail());
        self::assertSame([['mark' => 'b'], ConnectStream::WELL], [$this->now($stream)->cursor, $this->now($stream)->state]);
        self::assertSame(ConnectRun::WHOLE, $this->carry($this->ask($stream))->state);

        // Not even the new one is taken: then it is no old mark, and everything is not read over and over.
        $knows = [];
        $this->carry($this->ask($stream));
        self::assertSame(ConnectStream::STANDS, $this->now($stream)->state);
        self::assertTrue($this->now($stream)->next_at?->greaterThan(now()->addHours(23)));

        // Somebody asks for everything, and it goes on by the mark that came with it.
        [$knows, $new] = [['c'], 'c'];
        $this->carry($this->ask($stream, Taking::FULL, by: true));
        self::assertSame([['mark' => 'c'], ConnectStream::WELL], [$this->now($stream)->cursor, $this->now($stream)->state]);
        self::assertSame(ConnectRun::WHOLE, $this->carry($this->ask($stream))->state);
    }

    #[Test]
    public function a_page_for_people_between_two_pages_is_asked_past_at_the_same_place(): void
    {
        [, $stream] = $this->readFrom($this->ours, as: ['from_day' => '2026-11-01', 'mark_at' => now()]);
        $calls = 0;
        $this->theProviderGives(static function (Wanted $wanted) use (&$calls): Generator {
            for ($nth = (int) ($wanted->cursor['at'] ?? 0); $nth < 5; $nth++) {
                ++$calls === 4 && throw self::refused(Refused::NOT_AN_ANSWER, 'sign_in_page');
                yield self::page([self::order((string) $nth, '2026-12-01T00:00:00Z')], $nth === 4, ['at' => $nth + 1]);
            }
        });
        $run = $this->carry($this->ask($stream, Taking::FULL));
        self::assertSame([ConnectRun::WHOLE, 5, 5, 6], [$run->state, $run->pages, $run->rows_fresh, $calls]);
    }

    #[Test]
    public function a_long_history_that_broke_off_goes_on_from_the_page_it_broke_off_at(): void
    {
        [, $stream] = $this->readFrom($this->ours, as: ['from_day' => '2026-11-01', 'mark_at' => now(), 'next_at' => now()->addMonth(), 'every_minutes' => 44_640]);
        $isDown = true;
        $asked = [];
        $this->theProviderGives(static function (Wanted $wanted) use (&$isDown, &$asked): Generator {
            for ($nth = (int) ($wanted->cursor['at'] ?? 0); $nth < 5; $nth++) {
                $asked[] = $nth;
                $nth === 3 && $isDown && throw self::refused(Refused::NOT_AN_ANSWER, 'page');
                yield self::page([self::order((string) $nth, '2026-12-01T00:00:00Z')], $nth === 4, ['at' => $nth + 1]);
            }
        });
        $broken = $this->carry($this->ask($stream, Taking::FULL));
        self::assertSame([ConnectRun::PARTIAL, [0, 1, 2, 3, 3, 3, 3], []], [$broken->state, $asked, $this->now($stream)->covers], 'asked a few times and then told');

        $asked = [];
        $isDown = false;
        $this->travel(7)->hours();
        self::assertSame(1, app(Due::class)->work()['mended']);
        $next = $this->carry($this->last());
        self::assertSame([ConnectRun::WHOLE, (int) $broken->id, [3, 4]], [$next->state, (int) $next->goes_on_from, $asked]);
        self::assertSame([['2026-10-31T21:00:00Z', $broken->began_at->toIso8601ZuluString()]], $this->now($stream)->covers, 'up to when the first of them began');
    }

    #[Test]
    public function a_place_that_is_not_known_any_more_is_given_up_and_the_question_is_asked_from_its_beginning(): void
    {
        [, $stream] = $this->readFrom($this->ours, as: ['from_day' => '2026-12-01', 'mark_at' => now(), 'next_at' => now()->addMonth(), 'every_minutes' => 44_640]);
        $breaks = Refused::THEIR_FAULT;
        $this->theProviderGives(static function (Wanted $wanted) use (&$breaks): Generator {
            if ($wanted->cursor === null) {
                yield self::page([], false, ['at' => 'b']);
            }

            throw self::refused($breaks);
        });
        $this->carry($this->ask($stream, Taking::FULL));
        $breaks = Refused::GONE;
        $this->travel(7)->hours();
        app(Due::class)->work();
        self::assertSame([ConnectRun::FAILED, Refused::GONE], array_values($this->carry($this->last())->only(['state', 'why'])));
        self::assertNotSame(ConnectStream::STANDS, $this->now($stream)->state);

        $this->travel(7)->hours();
        app(Due::class)->work();
        self::assertSame([Taking::BACKFILL, null, null, ConnectRun::QUEUED], array_values($this->last()->only(['mode', 'cursor', 'goes_on_from', 'state'])));
    }

    #[Test]
    public function a_report_that_never_is_ready_is_looked_at_ever_more_seldom_and_ends_after_the_time_one_waits(): void
    {
        $this->app->bind(Known::REPORT.'invented_reports', static fn (): MakesAReport => new class implements MakesAReport
        {
            public function order(string $dataset, Wanted $wanted, array $settings): Call
            {
                return new Call("{$dataset}.order", 'POST', "{$settings['shop']}.shape-shop.example", '/api/v2/reports', [], ['since' => $wanted->since?->toIso8601ZuluString()]);
            }

            public function look(string $dataset, Reply $ordered): Call
            {
                return new Call("{$dataset}.look", 'GET', 'my-shop.shape-shop.example', "/api/v2/reports/{$ordered->body['number']}.json");
            }

            public function take(string $dataset, Reply $looked): ?Call
            {
                return null;
            }

            public function rows(string $dataset, Reply $taken): iterable
            {
                return [];
            }
        });
        $told = $this->shopWith([]);
        unset($told['messages']);
        $told['datasets'] = ['orders' => [
            'report' => ['kind' => 'invented_reports', 'asks' => [
                'order' => ['method' => 'POST', 'path' => '/api/v2/reports', 'reading' => 'It writes a report and changes nothing: https://docs.shape-shop.example/reports', 'body' => ['since' => '{since}']],
                'look' => ['path' => '/api/v2/reports/{key}.json'], 'take' => ['path' => '/api/v2/files/{key}.csv', 'answer' => 'csv'],
            ]],
            'rows' => '', 'by' => ['kind' => 'changed'], 'zone' => 'Asia/Kuwait',
            'map' => ['key' => 'id', 'state' => ['is' => 'placed'], 'placed_at' => ['at', 'moment:Y-m-d H:i'], 'currency' => 'currency', 'total' => ['total', 'money']],
        ]];
        $stream = $this->streamOf($this->sourceOf([1 => $told]));
        $this->provider(Manifest::of($told), ['orders.order' => [Http::response(['number' => 'r1'])], 'orders.look' => [Http::response(['ready' => false])]]);
        $run = $this->ask($stream);
        $from = now();
        $run = $this->carry($run, 200);

        self::assertSame([ConnectRun::FAILED, Refused::TOO_FAST, 'report_not_ready', 0], [$run->state, $run->why, $run->detail, $run->pages]);
        self::assertEqualsWithDelta(36, $from->diffInHours(now(), true), 1.5);
        self::assertLessThan(80, count($this->sent));
        self::assertCount(1, array_filter($this->sent, static fn ($one): bool => $one->method() === 'POST'), 'ordered once');
    }

    #[Test]
    public function of_a_shop_with_few_orders_most_are_not_taken_for_gone_because_a_list_was_short(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $keys = range(1, 20);
        $this->theProviderGives(static function () use (&$keys): array {
            return [self::page(array_map(static fn (int $key): Row => self::order((string) $key, '2026-12-23T11:10:00Z'), $keys))];
        });
        $days = new Span(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-23'));
        $this->carry($this->ask($stream, Taking::BACKFILL, $days, true));
        $compare = function (array $there, bool $isBelieved = false) use (&$keys, $stream, $days): array {
            $keys = $there;
            $this->travel(1)->minutes();
            $run = $this->carry(app(RunDesk::class)->ask($this->now($stream), Taking::RECONCILE, $days, $this->insider, $isBelieved));

            return [$run->rows_gone, $run->why];
        };

        self::assertSame([0, 'missing_not_believed'], $compare([1]));
        // Many that are new do not make up for those that stood here.
        self::assertSame([0, 'missing_not_believed'], $compare([1, ...range(100, 160)]));
        self::assertSame([3, null], $compare([...range(1, 17), ...range(100, 160)]));
        self::assertSame([74, null], $compare([1, 2, 3, 4], true));
    }

    #[Test]
    public function one_that_a_person_halts_stays_halted_whatever_the_clock_was_about_to_do(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $run = $this->ask($stream);
        $stop = app(Stops::class)->stop($this->ours, null, 'pause', null, $this->owner);
        $this->slice($run);
        app(Stops::class)->lift($stop, null, $this->owner);
        $this->onceTheDatabaseIsAsked('"connect_sources"', fn () => app(RunDesk::class)->stop($this->now($run), $this->insider));
        self::assertSame(0, app(Due::class)->work()['gone_on']);
        self::assertSame([ConnectRun::STOPPED, RunDesk::BY_A_PERSON, (int) $this->insider->id], array_values($this->now($run)->only(['state', 'why', 'stopped_by'])));
    }

    #[Test]
    public function a_worker_that_failed_lets_go_of_its_own_lease_and_of_no_other(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $run = $this->now($this->ask($stream));
        $dead = new ReadASource((int) $run->legal_entity_id, (int) $run->id, (string) $run->turn);
        $run->update(['state' => ConnectRun::RUNNING, 'lease' => $dead->turn, 'lease_until' => now()->addMinutes(4), 'began_at' => now()]);
        $this->travel(5)->minutes();
        self::assertSame(1, app(Due::class)->work()['taken_up']);
        $next = $this->sentLast();
        self::assertNotSame($dead->turn, $next->turn);
        $this->theProviderGives(static function () use ($dead): Generator {
            // The second worker reads, and the queue says now that the first one is dead.
            $dead->failed(new \RuntimeException('killed'));
            yield self::page([self::order('1', '2026-12-23T11:10:00Z')]);
        });
        $next->handle(app(Runner::class));
        self::assertSame([ConnectRun::WHOLE, 1], array_values($this->now($run)->only(['state', 'pages'])));

        // One that fails itself is taken up again, and one the queue only handed out twice is left to whoever has it.
        $this->travel(1)->hours();
        $run = $this->now($this->ask($stream));
        $own = $this->sentLast();
        $run->update(['state' => ConnectRun::RUNNING, 'lease' => $own->turn, 'lease_until' => now()->addMinutes(4), 'began_at' => now()]);
        $own->failed(new MaxAttemptsExceededException('twice'));
        self::assertSame(ConnectRun::RUNNING, $this->now($run)->state);
        $own->failed(new \RuntimeException('broke'));
        self::assertSame([ConnectRun::QUEUED, 'the_worker_stopped', 1], array_values($this->now($run)->only(['state', 'why', 'tries'])));
    }

    #[Test]
    public function a_reading_that_stood_still_for_days_waits_for_the_provider_as_long_as_any_other(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $turn = 0;
        $this->theProviderGives(static function (Wanted $wanted) use (&$turn): Generator {
            if (++$turn === 1) {
                yield self::page([self::order('1', '2026-12-23T11:10:00Z')], false, ['at' => 'b']);
            }

            $turn > 3 || throw self::refused(Refused::TOO_FAST, after: 5);
            yield self::page([self::order('2', '2026-12-23T11:20:00Z')]);
        });
        $run = $this->ask($stream);
        $this->slice($run);
        $stop = app(Stops::class)->stop($this->ours, null, 'pause', null, $this->owner);
        $this->travel(1)->hours();
        $this->slice($run);
        $this->travel(2)->days();
        app(Stops::class)->lift($stop, null, $this->owner);
        app(Due::class)->work();
        $this->slice($run);
        self::assertSame([ConnectRun::QUEUED, Refused::TOO_FAST], array_values($this->now($run)->only(['state', 'why'])));

        // Nor is it the provider's silence that no worker came for two days.
        $this->travel(2)->days();
        $this->slice($run);
        self::assertSame(ConnectRun::QUEUED, $this->now($run)->state);
        $run = $this->carry($run);
        self::assertSame([ConnectRun::WHOLE, 2, 'b'], [$run->state, $run->rows_fresh, $this->wanted[3]->cursor['at']]);
    }

    #[Test]
    public function of_the_jobs_that_were_sent_for_one_reading_one_has_its_turn_and_the_others_come_to_nothing(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $run = $this->ask($stream);

        for ($minute = 0; $minute < 60; $minute++) {
            $this->travel(1)->minutes();
            app(Due::class)->work();
        }

        $jobs = Queue::pushed(ReadASource::class);
        self::assertLessThanOrEqual(12, $jobs->count());
        self::assertCount(1, $jobs->pluck('turn')->unique(), 'the first that was sent has not lost its place');

        // Another reading of the account is under way, so the first of them waits, and it alone comes again.
        $other = ConnectRun::query()->withoutLegalEntityScope()->create($run->only(['legal_entity_id', 'connect_source_id', 'connect_stream_id', 'connect_account_id']) + ['lane' => ConnectRun::PAST, 'mode' => Taking::BACKFILL, 'state' => ConnectRun::RUNNING, 'lease' => '00000000-0000-0000-0000-000000000002', 'lease_until' => now()->addMinutes(4), 'due_at' => now()]);
        $jobs->each(static fn (ReadASource $one) => $one->handle(app(Runner::class)));
        self::assertCount($jobs->count() + 1, Queue::pushed(ReadASource::class));
        self::assertSame($this->now($run)->turn, $this->sentLast()->turn);
        $other->update(['state' => ConnectRun::FAILED, 'why' => 'replaced', 'ended_at' => now(), 'lease' => null, 'lease_until' => null]);
        $this->travel(5)->minutes();
        $this->sentLast()->handle(app(Runner::class));
        self::assertSame(ConnectRun::WHOLE, $this->now($run)->state);
    }

    #[Test]
    public function holes_and_silence_of_one_company_are_seen_however_many_streams_of_another_stand_still(): void
    {
        [$account] = $this->connected($this->shape('shape_shop'), $this->theirs);

        for ($nth = 0; $nth < Due::AT_ONCE; $nth++) {
            $this->streamOf($this->giveSource($account, $this->theirs, key: 'x'.$nth), as: ['from_day' => '2026-11-01', 'covers' => [['2026-12-01T00:00:00Z', '2026-12-20T12:00:00Z']], 'state' => 'well', 'whole_at' => now()->subDays(3)]);
        }

        app(Stops::class)->stop($this->theirs, null, 'pause', null, $this->owner);
        $this->travel(1)->minutes();
        $this->readFrom($this->ours, as: ['from_day' => '2026-12-01', 'covers' => [['2026-12-15T00:00:00Z', '2026-12-20T12:00:00Z']], 'state' => 'well', 'whole_at' => now()->subDays(3)]);
        $found = ['mended' => 0, 'late' => 0];

        for ($turn = 0; $turn < 2; $turn++) {
            $did = app(Due::class)->work();
            $found = ['mended' => $found['mended'] + $did['mended'], 'late' => $found['late'] + $did['late']];
            $this->travel(1)->minutes();
        }

        self::assertSame(['mended' => 1, 'late' => 1], $found);
    }

    #[Test]
    public function a_row_asked_for_beside_others_is_asked_for_too_or_it_is_said_that_it_cannot_be_now(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $desk = app(RunDesk::class);
        $isRefused = null;
        $this->theProviderGives(function (Wanted $wanted) use ($desk, $stream, &$isRefused): array {
            try {
                $isRefused ??= $desk->askForThese($stream, ['9'], $this->insider)->id;
            } catch (RunRefused $refused) {
                $isRefused = $refused->problem;
            }

            return [self::page([self::order((string) $wanted->key, '2026-12-23T11:10:00Z')])];
        });
        $run = $desk->askForThese($stream, ['7'], $this->insider);
        self::assertSame([$run->id, $run->id], [$desk->askForThese($stream, ['8', '7'], $this->insider)->id, $desk->askForThese($stream, ['7'], $this->insider)->id]);
        self::assertSame(['keys' => ['7', '8']], $this->now($run)->cursor);
        $this->carry($run);
        self::assertSame(['7', '8'], array_map(static fn (Wanted $one): ?string => $one->key, $this->wanted));
        self::assertSame('another_one_reads', $isRefused, 'while it is carried');

        // That somebody believes what is missing is something else than the same comparison before anybody looked.
        $days = new Span(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-23'));
        $compares = $desk->ask($stream, Taking::RECONCILE, $days);
        self::assertSame([$compares->id, true], [$desk->ask($stream, Taking::RECONCILE, $days, $this->insider, isBelieved: true)->id, $this->now($compares)->is_believed]);
    }

    #[Test]
    public function a_day_that_is_missing_at_the_beginning_is_read_by_itself(): void
    {
        [, $stream] = $this->readFrom($this->ours, as: ['from_day' => '2026-12-13', 'covers' => [['2026-12-13T21:00:00Z', '2026-12-23T12:00:00Z']], 'state' => 'well', 'whole_at' => now()]);
        self::assertSame(1, app(Due::class)->work()['mended']);
        self::assertSame(['2026-12-13', '2026-12-13'], [$this->last()->from_day?->toDateString(), $this->last()->to_day?->toDateString()]);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $this->carry($this->last());
        self::assertSame([['2026-12-12T21:00:00Z', '2026-12-23T12:00:00Z']], $this->now($stream)->covers);
        $this->travel(7)->hours();
        self::assertSame(0, app(Due::class)->work()['mended']);
    }

    private function ask(ConnectStream $stream, string $mode = Taking::INCREMENTAL, ?Span $days = null, bool $by = false): ConnectRun
    {
        return app(RunDesk::class)->ask($this->now($stream), $mode, $days, $by ? $this->insider : null);
    }

    private function last(): ConnectRun
    {
        return ConnectRun::query()->withoutLegalEntityScope()->where('lane', ConnectRun::PAST)->latest('id')->firstOrFail();
    }

    private function sentLast(): ReadASource
    {
        return Queue::pushed(ReadASource::class)->last();
    }

    /** @return array{0: string, 1: ?string, 2: ?string} */
    private function health(ConnectSource $source): array
    {
        $its = app(LegalEntityContext::class)->runOnly((int) $source->legal_entity_id, static fn (): AccountState => app(Health::class)->of(ConnectAccount::query()->findOrFail($source->connect_account_id)));

        return [$its->state, $its->why, $its->next];
    }

    /** @param  array<string, mixed>  $as */
    private function streamOf(ConnectSource $source, string $dataset = 'orders', array $as = []): ConnectStream
    {
        return ConnectStream::query()->create($as + ['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => $dataset, 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour()])->refresh();
    }

    /**
     * The invented shop with another reading of its orders.
     *
     * @param  array<string, mixed>  $orders
     * @param  list<string>  $without
     * @return array<string, mixed>
     */
    private function shopWith(array $orders, array $without = []): array
    {
        $told = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');
        $told['datasets']['orders'] = array_diff_key($orders + $told['datasets']['orders'], array_flip($without));

        return $told;
    }

    /** @param  array<int, array<string, mixed>>  $versions */
    private function sourceOf(array $versions): ConnectSource
    {
        $this->app->instance(Manifests::class, new Manifests([new class($versions) implements GivesManifests
        {
            /** @param  array<int, array<string, mixed>>  $versions */
            public function __construct(private readonly array $versions) {}

            public function origin(): string
            {
                return ConnectAccount::SHIPPED;
            }

            public function all(?int $company = null): array
            {
                return [end($this->versions) ?: []];
            }

            public function find(string $provider, ?int $version, int $company): ?array
            {
                return $provider === 'shape_shop' ? $this->versions[$version ?? array_key_last($this->versions)] ?? null : null;
            }
        }]));

        return $this->connected(Manifest::of($versions[1]), $this->ours)[1];
    }

    /** Something happens beside: once, right after the database was asked for something with this word in it. */
    private function onceTheDatabaseIsAsked(string $word, \Closure $does): void
    {
        $isDone = false;
        DB::listen(static function ($query) use (&$isDone, $word, $does): void {
            if (! $isDone && str_starts_with($query->sql, 'select') && str_contains($query->sql, $word)) {
                $isDone = true;
                $does();
            }
        });
    }
}
