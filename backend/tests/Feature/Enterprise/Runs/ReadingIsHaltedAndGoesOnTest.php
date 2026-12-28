<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Runs;

use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Runs\AccountState;
use App\Domain\Connect\Runs\Due;
use App\Domain\Connect\Runs\Ending;
use App\Domain\Connect\Runs\Health;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\RunRefused;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Connect\Runs\StreamDesk;
use App\Domain\Enterprise\Contracts\SaysWhatIsStopped;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Models\ConnectAccount;
use App\Models\ConnectRefused;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricOrder;
use App\Models\FabricRecord;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/** Stopped by a person, by a switch, or by a right that ended: nothing more is asked, nothing is lost, and it goes on where it was. */
final class ReadingIsHaltedAndGoesOnTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use PlaysReadings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheReadings([Permissions::ENTERPRISE_CONNECT]);
    }

    #[Test]
    public function a_page_that_was_on_its_way_when_everything_was_stopped_is_not_taken_in_and_is_asked_for_again(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        [, $other] = $this->readFrom($this->ownBooks);
        $stops = app(Stops::class);
        $stop = null;
        $this->theProviderGives(function (Wanted $wanted, ConnectSource $asked) use (&$stop, $stops, $source): Generator {
            if ($wanted->cursor === null && $asked->id === $source->id) {
                yield self::page([self::order('1', '2026-12-23T11:10:00Z')], false, ['at' => 'b']);
                $stop = $stops->stop($this->ours, null, 'The shop is being moved', null, $this->insider);
            }

            yield self::page([self::order('2', '2026-12-23T11:20:00Z')]);
        });
        $run = $this->carry($this->ask($stream));

        self::assertSame([ConnectRun::STOPPED, 'stopped', 1, ['at' => 'b']], [$run->state, $run->why, $run->pages, $run->cursor]);
        self::assertSame(Covered::HALTED, $this->covered($source)->state);
        self::assertSame([(int) $this->ours->id], app(SaysWhatIsStopped::class)->among([(int) $this->ours->id, (int) $this->ownBooks->id]), 'what else works on it stops as well');
        self::assertSame(ConnectRun::WHOLE, $this->carry($this->ask($other))->state, 'another company reads on');

        // Nothing begins, by hand or by the clock, and a stop is no fault that would be told as one.
        $this->travel(3)->hours();
        self::assertSame([0, 0], [app(Due::class)->work()['gone_on'], app(Due::class)->work()['late']]);
        $this->isRefused('not_now', fn () => app(RunDesk::class)->ask($stream, Taking::INCREMENTAL, null, $this->insider));

        $stops->lift($stop, 'It is moved', $this->insider);
        self::assertSame(1, app(Due::class)->work()['gone_on']);
        $run = $this->carry($run);
        self::assertSame([ConnectRun::WHOLE, 2, 2], [$run->state, $run->pages, $run->rows_fresh]);
        self::assertSame(['enterprise.runs.stopped', 'enterprise.runs.let_go_on'], DB::table('audit_logs')->whereIn('action', ['enterprise.runs.stopped', 'enterprise.runs.let_go_on'])->orderBy('id')->pluck('action')->all());
        self::assertSame(0, DB::table('audit_logs')->where('context', 'like', '%being moved%')->count(), 'what a person typed stands with the stop alone');
    }

    #[Test]
    public function a_stop_is_about_one_account_or_one_provider_or_everything_and_ends_by_itself_where_that_was_said(): void
    {
        [$source] = $this->readFrom($this->ours);
        [$ads] = $this->readFrom($this->ours, 'shape_ads', 'ad_days', key: 'act-1');
        [$others] = $this->readFrom($this->ownBooks);
        $stops = app(Stops::class);
        $account = static fn (ConnectSource $one): ConnectAccount => ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($one->connect_account_id);
        $held = fn (): array => array_map(static fn (ConnectSource $one): bool => $stops->holds($account($one)), [$source, $ads, $others]);

        $one = $stops->stop($this->ours, $account($source), 'Too much at once', CarbonImmutable::parse('2026-12-23 14:00:00'), $this->insider);
        self::assertSame([true, false, false], $held());
        self::assertSame($one->id, $stops->stop($this->ours, $account($source), 'Still too much', CarbonImmutable::parse('2026-12-23 15:00:00'), $this->insider)->id);
        $this->travel(4)->hours();
        self::assertSame([false, false, false], $held());

        $stops->stop($this->ours, 'shape_ads', 'The provider asked for it', null, $this->insider);
        self::assertSame([false, true, false], $held());
        $stops->stopEverywhere('shape_shop', 'A fault of the connector', null, $this->owner);
        self::assertSame([true, true, true], $held());
        $stops->liftEverywhere('shape_shop', $this->owner);
        self::assertSame([false, true, false], $held());
        $stops->stopEverywhere(null, 'Everything', null, $this->owner);
        self::assertSame([true, true, true], $held());
        self::assertCount(2, app(SaysWhatIsStopped::class)->among([(int) $this->ours->id, (int) $this->ownBooks->id]));
    }

    /** What the manifest of a connector says that it is for decides; one that nobody can look up is asked nothing. */
    #[Test]
    public function a_stop_of_one_area_is_about_every_provider_of_it_and_no_other(): void
    {
        [$shop] = $this->readFrom($this->ours);
        [$ads] = $this->readFrom($this->ours, 'shape_ads', 'ad_days', key: 'act-1');
        [$others] = $this->readFrom($this->ownBooks);
        $account = static fn (ConnectSource $one): ConnectAccount => ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($one->connect_account_id);
        $held = fn (): array => array_map(static fn (ConnectSource $one): bool => app(Stops::class)->holds($account($one)), [$shop, $ads, $others]);
        $address = "/api/v1/enterprise/companies/{$this->ours->id}/reading-stops";
        $this->actingAs($this->insider);

        $this->postJson($address, ['scope' => 'area', 'why' => 'No area is named'])->assertUnprocessable();
        $stop = $this->postJson($address, ['scope' => 'area', 'area' => 'marketing', 'why' => 'The budget is not clear'])->assertCreated()->json('data');
        self::assertSame(['area', 'marketing', null], [$stop['scope']['code'], $stop['area']['code'], $stop['provider']]);
        self::assertSame([false, true, false], $held());
        self::assertContains('marketing', array_column($this->getJson($address)->assertOk()->json('areas'), 'code'));

        DB::table('connect_accounts')->where('id', $shop->connect_account_id)->update(['manifest_version' => 99]);
        self::assertSame([true, true, false], $held());
        $this->postJson("{$address}/{$stop['id']}/end", ['why' => 'It is clear now'])->assertOk();
        self::assertSame([false, false, false], $held());
        self::assertSame(['enterprise.runs.stopped', 'enterprise.runs.let_go_on'], DB::table('audit_logs')->where('action', 'like', 'enterprise.runs.%')->orderBy('id')->pluck('action')->all());
    }

    #[Test]
    public function the_center_turned_off_and_on_again_goes_on_where_it_was_and_what_came_meanwhile_is_read(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(function (): Generator {
            if (count($this->wanted) === 1) {
                yield self::page([self::order('1', '2026-12-23T11:10:00Z')], false, ['at' => 'b']);
                $this->turnTheEnterprise(false, $this->ours);
            }

            yield self::page([self::order('2', '2026-12-23T11:20:00Z')]);
        });
        $run = $this->carry($this->ask($stream));
        self::assertSame([ConnectRun::STOPPED, 'off'], [$run->state, $run->why]);

        $this->travel(2)->days();
        app(Due::class)->work();
        self::assertCount(1, $this->wanted);
        $this->turnTheEnterprise(true, $this->ours);
        self::assertSame(1, app(Due::class)->work()['gone_on']);
        self::assertSame(ConnectRun::WHOLE, $this->carry($run)->state);
        self::assertTrue($this->now($stream)->mark_at?->equalTo('2026-12-23 12:00:00'), 'it moves to when that reading began, and no further');
        $this->carry($this->ask($stream));
        self::assertSame([Covered::WHOLE, []], [$this->covered($source)->state, $this->covered($source)->holes]);
    }

    #[Test]
    public function what_a_person_halted_only_a_person_lets_go_on(): void
    {
        [, $stream] = $this->readFrom($this->ours);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $desk = app(RunDesk::class);
        $run = $desk->stop($this->ask($stream), $this->insider);

        self::assertNull($this->slice($run));
        $this->travel(2)->hours();
        self::assertSame(0, app(Due::class)->work()['gone_on']);
        self::assertSame([ConnectRun::STOPPED, RunDesk::BY_A_PERSON], [$this->now($run)->state, $this->now($run)->why]);
        self::assertSame(ConnectRun::WHOLE, $this->carry($desk->goOn($run, $this->insider))->state);
        $this->isRefused('it_is_over', fn () => $desk->stop($run, $this->insider));
    }

    #[Test]
    public function a_right_that_ends_in_the_middle_stops_the_account_and_is_told_once(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        $second = ConnectStream::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'dataset' => 'returns', 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'next_at' => now()->addHour()]);
        $heard = $this->listening();
        $this->theProviderGives(static function (Wanted $wanted) use (&$isRenewed): Generator {
            if ($isRenewed !== true) {
                $wanted->cursor === null && yield self::page([self::order('1', '2026-12-23T11:10:00Z')], false, ['at' => 'b']);

                throw self::refused(Refused::AUTHORITY_ENDED);
            }

            yield self::page([self::order('2', '2026-12-23T11:20:00Z')]);
        });
        $run = $this->carry($this->ask($stream));
        self::assertSame([ConnectRun::STOPPED, 'state_needs_authority', 1], [$run->state, $run->why, $run->pages]);
        $this->isRefused('not_now', fn () => $this->ask($second));

        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($source->connect_account_id);
        self::assertSame([ConnectAccount::NEEDS_AUTHORITY, [SourceNews::AUTHORITY_ENDED]], [$account->state, array_column($heard->all, 'kind')]);
        $told = DB::table('notifications')->where('type', 'enterprise_source')->pluck('user_id')->all();
        self::assertContains($this->insider->id, $told);
        self::assertNotContains($this->stranger->id, $told);
        self::assertSame(count($told), count(array_unique($told)));
        $health = $this->health($account);
        self::assertSame([AccountState::FAILING, 'state_needs_authority', 'renew_the_right'], [$health->state, $health->why, $health->next]);

        // Given again, it goes on with the page it was at.
        $isRenewed = true;
        $account->update(['state' => ConnectAccount::ACTIVE, 'state_why' => null]);
        self::assertSame(1, app(Due::class)->work()['gone_on']);
        $run = $this->carry($run);
        self::assertSame([ConnectRun::WHOLE, 2], [$run->state, $run->rows_fresh]);
    }

    #[Test]
    public function an_account_is_well_because_a_reading_came_to_its_end_and_for_no_other_reason(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($source->connect_account_id);
        $account->update(['asked_at' => now(), 'answered_at' => now()]);
        self::assertSame([AccountState::UNKNOWN, 'never'], [$this->health($account)->state, $this->health($account)->why]);

        $refuses = true;
        $this->theProviderGives(static function () use (&$refuses): array {
            return [self::page([self::order('1', '2026-12-23T11:10:00Z')], refused: $refuses ? [['key' => '2', 'why' => 'not_an_amount', 'field' => 'total', 'given' => 'text']] : [])];
        });
        $this->carry($this->ask($stream));
        $health = $this->health($account);
        self::assertSame([AccountState::DEGRADED, 'kept_aside', 'look_at_what_was_refused', 1], [$health->state, $health->why, $health->next, $health->evidence['kept_aside']]);

        // The same row turned down again is the same thing to look at.
        $this->travel(1)->hours();
        $this->carry($this->ask($stream));
        $aside = ConnectRefused::query()->withoutLegalEntityScope()->sole();
        self::assertSame([2, 'not_an_amount', 'total'], [$aside->times, $aside->why, $aside->field]);

        // Asked for by its number it comes in after all, and nothing waits any more.
        $this->theProviderGives(static fn (Wanted $wanted): array => [self::page([self::order((string) $wanted->key, '2026-12-23T12:30:00Z')])]);
        $this->carry(app(RunDesk::class)->askForThese($stream, ['2'], $this->insider));
        self::assertSame('2', $this->wanted[0]->key);
        self::assertSame(ConnectRefused::PLAYED, $aside->refresh()->state);
        $refuses = false;
        self::assertSame([AccountState::HEALTHY, null, null], [$this->health($account)->state, $this->health($account)->why, $this->health($account)->next]);

        $this->travel(5)->hours();
        self::assertSame([AccountState::DEGRADED, 'late', 'read_now'], [$this->health($account)->state, $this->health($account)->why, $this->health($account)->next]);
    }

    #[Test]
    public function a_source_that_is_late_says_so_once_and_again_only_after_it_was_well(): void
    {
        [$source, $stream] = $this->readFrom($this->ours, as: ['next_at' => now()->addMonth()]);
        $heard = $this->listening();
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $this->carry($this->ask($stream));
        self::assertSame(0, app(Due::class)->work()['late']);
        $this->travel(4)->hours();
        self::assertSame([1, 0], [app(Due::class)->work()['late'], app(Due::class)->work()['late']]);
        self::assertSame([[SourceNews::LATE, (int) $source->id, 'orders']], array_map(static fn (SourceNews $one): array => [$one->kind, $one->source, $one->dataset], $heard->all));
        $this->carry($this->ask($stream));
        self::assertNull($this->now($stream)->late_since);
        $this->travel(4)->hours();
        self::assertSame(1, app(Due::class)->work()['late']);
    }

    #[Test]
    public function a_corrected_reader_changes_what_was_read_before_once_and_asks_nobody(): void
    {
        [$source, $stream] = $this->readFrom($this->ours);
        $this->app->forgetInstance(ReadsASource::class);
        $this->provider($this->shape('shape_shop'));
        $run = $this->carry(app(RunDesk::class)->ask($stream, Taking::FULL));
        self::assertSame(ConnectRun::WHOLE, $run->state);
        $before = $this->facts();
        self::assertContains('shipped', $before);

        $corrected = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');
        $corrected['datasets']['orders']['map']['state'] = ['state', 'one_of' => ['open' => 'placed', 'packed' => 'processing', 'sent' => 'delivered', 'done' => 'completed', 'cancelled' => 'cancelled']];
        $this->theManifestIs($corrected);
        ConnectAccount::query()->withoutLegalEntityScope()->whereKey($source->connect_account_id)->update(['manifest_version' => 2]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $records = FabricRecord::query()->withoutLegalEntityScope()->count();

        $run = $this->carry(app(RunDesk::class)->ask($stream, Taking::REPLAY, null, $this->insider));
        $changed = count(array_keys($before, 'shipped', true));
        self::assertSame([ConnectRun::WHOLE, $changed], [$run->state, $run->rows_changed]);
        self::assertSame(array_map(static fn (string $one): string => $one === 'shipped' ? 'delivered' : $one, $before), $this->facts());
        self::assertSame($records + $changed, FabricRecord::query()->withoutLegalEntityScope()->count(), 'as it was told before stays beside it');

        $run = $this->carry(app(RunDesk::class)->ask($stream, Taking::REPLAY, null, $this->insider));
        self::assertSame([ConnectRun::WHOLE, 0, 0], [$run->state, $run->rows_changed, $run->rows_fresh]);
        self::assertSame($records + $changed, FabricRecord::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function what_is_gone_is_marked_where_everything_was_read_and_far_too_much_of_it_is_not_believed(): void
    {
        [, $stream] = $this->readFrom($this->ours, as: ['from_day' => '2026-12-01']);
        $keys = array_map(strval(...), range(1, 40));
        $this->theProviderGives(static function () use (&$keys): array {
            return [self::page(array_map(static fn (string $key): mixed => self::order($key, '2026-12-23T11:10:00Z'), $keys))];
        });
        $desk = app(RunDesk::class);
        $days = new Span(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-23'));
        $this->carry($desk->ask($stream, Taking::BACKFILL, $days, $this->insider));
        $keys = array_slice($keys, 0, 39);
        $this->travel(1)->minutes();
        $run = $this->carry($desk->ask($stream, Taking::RECONCILE, $days, $this->insider));
        self::assertSame([ConnectRun::WHOLE, 1], [$run->state, $run->rows_gone]);

        // The right became narrower at the provider, and most of it is simply not told.
        $keys = array_slice($keys, 0, 5);
        $run = $this->carry($desk->ask($stream, Taking::RECONCILE, $days, $this->insider));
        self::assertSame([0, 'missing_not_believed'], [$run->rows_gone, $run->why]);
        $run = $this->carry($desk->ask($stream, Taking::RECONCILE, $days, $this->insider, isBelieved: true));
        self::assertSame(34, $run->rows_gone);
    }

    #[Test]
    public function what_is_read_and_how_often_is_chosen_within_what_the_provider_lets(): void
    {
        [, $source] = $this->connected($this->shape('shape_shop'), $this->ours);
        $this->theProviderGives(static fn (): array => [self::page([])]);
        $desk = app(StreamDesk::class);
        $this->isRefused('too_often', fn () => $desk->choose($source, 'orders', true, 5, null, $this->insider));
        $this->isRefused('before_its_history', fn () => $desk->choose($source, 'orders', true, 60, CarbonImmutable::parse('2020-01-01'), $this->insider));
        $this->isRefused('not_by_days', fn () => $desk->choose($source, 'returns', true, 60, CarbonImmutable::parse('2026-12-01'), $this->insider));

        $stream = $desk->choose($source, 'orders', true, null, CarbonImmutable::parse('2026-12-01'), $this->insider);
        self::assertSame([true, 60, '2026-12-01'], [$stream->is_on, $stream->every_minutes, $stream->from_day?->toDateString()]);
        self::assertTrue($stream->next_at?->isFuture() && $stream->next_at->lessThanOrEqualTo(now()->addHour()));
        $history = ConnectRun::query()->withoutLegalEntityScope()->sole();
        self::assertSame([Taking::FULL, ConnectRun::PAST], [$history->mode, $history->lane]);

        // Turned off, a reading under way ends where it is. On again, nothing in between is missing.
        $desk->choose($source, 'orders', false, 60, null, $this->insider);
        self::assertSame([ConnectRun::FAILED, 'turned_off'], [$this->now($history)->state, $this->now($history)->why]);
        $this->isRefused('not_now', fn () => $this->ask($this->now($stream)));
        $this->travel(3)->days();
        $stream = $desk->choose($source, 'orders', true, 120, null, $this->insider);
        self::assertTrue($stream->mark_at?->equalTo('2026-12-23 12:00:00'));
        self::assertSame(3, DB::table('audit_logs')->where('action', 'enterprise.runs.stream_chosen')->count());
        self::assertSame(1, app(Due::class)->work()['mended'], 'the history that broke off is read by itself');
    }

    private function ask(ConnectStream $stream): ConnectRun
    {
        return app(RunDesk::class)->ask($stream, Taking::INCREMENTAL);
    }

    private function covered(ConnectSource $source): Covered
    {
        return $this->inCompany($this->ours, $this->owner, static fn (): Covered => app(TellsHowFarASourceGoes::class)->of((int) $source->id, 'orders'));
    }

    private function health(ConnectAccount $account): AccountState
    {
        return $this->inCompany($this->ours, $this->owner, static fn (): AccountState => app(Health::class)->of($account->fresh()));
    }

    /** @return list<string> */
    private function facts(): array
    {
        return FabricOrder::query()->withoutLegalEntityScope()->orderBy('key')->pluck('state')->all();
    }

    private function listening(): object
    {
        $heard = new class implements HearsOfASource
        {
            /** @var list<SourceNews> */
            public array $all = [];

            public function hear(SourceNews $news): void
            {
                $this->all[] = $news;
            }
        };
        $this->app->instance('heard', $heard);
        $this->app->tag('heard', HearsOfASource::TAG);
        $this->app->forgetInstance(Ending::class);

        return $heard;
    }

    /** @param  array<string, mixed>  $second  the version beside the one that shipped */
    private function theManifestIs(array $second): void
    {
        $first = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');
        $this->app->instance(Manifests::class, new Manifests([new class([1 => $first, 2 => ['version' => 2] + $second]) implements GivesManifests
        {
            /** @param  array<int, array<string, mixed>>  $versions */
            public function __construct(private readonly array $versions) {}

            public function origin(): string
            {
                return ConnectAccount::SHIPPED;
            }

            public function all(?int $company = null): array
            {
                return [$this->versions[2]];
            }

            public function find(string $provider, ?int $version, int $company): ?array
            {
                return $provider === 'shape_shop' ? $this->versions[$version ?? 2] ?? null : null;
            }
        }]));
    }

    private function isRefused(string $problem, \Closure $does): void
    {
        try {
            $does();
            self::fail($problem);
        } catch (RunRefused $refused) {
            self::assertSame($problem, $refused->problem);
        }
    }
}
