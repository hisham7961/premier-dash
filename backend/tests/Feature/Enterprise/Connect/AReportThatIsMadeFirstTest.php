<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Reading\Making;
use App\Domain\Connect\Runs\AccountState;
use App\Domain\Connect\Runs\Due;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStorage;
use App\Models\ConnectStream;
use App\Models\FabricCampaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\LivesWithAnAccount;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/**
 * A provider that makes a report before it answers: ordered once, waited for without a worker, fetched from a place that
 * was named, and taken whole or not at all. The provider and everything it says is invented.
 */
final class AReportThatIsMadeFirstTest extends TestCase
{
    use EnterpriseWorld;
    use LivesWithAnAccount;
    use PlaysAProvider;
    use PlaysReadings;
    use RefreshDatabase;

    private const CLOUD = 'bucket-7.shape-cloud.example';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheReadings();
    }

    #[Test]
    public function it_is_ordered_once_its_number_is_kept_at_once_and_nobody_waits_beside_it(): void
    {
        $stream = $this->reads('campaigns', approved: true);
        $this->provider($this->reports(), ['campaigns.waits' => [Http::response(['report' => ['state' => 'writing']]), Http::response(['report' => ['state' => 'writing']]), self::fromFile($this->folder(), 'campaigns.waits', 1)]]);
        $run = $this->ask($stream);
        $waits = $this->slice($run);

        $run = $this->now($run);
        self::assertSame([ConnectRun::QUEUED, 'report_not_ready', 'rep-2', null], [$run->state, $run->detail, $run->cursor['at']['made']['number'], $run->lease]);
        self::assertCount(1, $this->sent, 'nobody looks at a report that was ordered this moment');
        self::assertGreaterThanOrEqual(60, $waits);
        self::assertLessThan(120, $waits);

        // The worker that comes next knows nothing of the first one but this place.
        $run = $this->carry($run);
        self::assertSame('whole  2', $run->state.' '.$run->detail.' '.FabricCampaign::query()->withoutLegalEntityScope()->count());
        self::assertCount(1, $this->posts(), 'the same list is not ordered twice while it is made');
        self::assertCount(1, array_filter($this->sent, static fn (Request $one): bool => str_contains($one->url(), self::CLOUD)));
        self::assertSame(['store-1'], $this->sent[0]->header('Account'), 'the source stands in the header it is asked for in');
    }

    #[Test]
    public function where_nobody_has_said_yes_to_the_storage_it_stands_still_and_the_account_shows_the_whole_name(): void
    {
        $logged = $this->logged();
        $stream = $this->reads('campaigns');
        $account = ConnectAccount::query()->withoutLegalEntityScope()->sole();
        $this->provider($this->reports());
        $run = $this->carry($this->ask($stream));
        self::assertSame([ConnectRun::STOPPED, 'storage_not_approved'], [$run->state, $run->why]);
        self::assertSame([], array_filter($this->sent, static fn (Request $one): bool => str_contains($one->url(), 'shape-cloud')), 'nothing was asked there');

        ConnectStream::query()->withoutLegalEntityScope()->update(['next_at' => now()->addDay()]);
        // Whoever looks on does not make the provider answer the same again and again.
        $asked = count($this->sent);
        $this->travel(20)->minutes();
        app(Due::class)->work();
        self::assertSame([ConnectRun::STOPPED, $asked], [$this->now($run)->state, count($this->sent)]);

        $life = $this->say('get', "accounts/{$account->id}/life")->assertOk()->json('data');
        self::assertSame([[self::CLOUD, 'asked']], array_map(static fn (array $one): array => [$one['host'], $one['state']], $life['storages']));
        self::assertContains('decide_storage', $life['may']);
        $at = "accounts/{$account->id}/storages/{$life['storages'][0]['id']}";
        $yes = ['approve' => true, 'host' => self::CLOUD];

        // Without a password of a moment ago, without the right, with another name, or for an account that did not meet it: no.
        self::assertContains($this->say('put', $at, $yes, isFresh: false)->status(), [401, 403, 423]);
        $this->say('put', $at, $yes, as: $this->insider)->assertForbidden();
        $this->say('put', $at, ['approve' => true, 'host' => 'bucket-8.shape-cloud.example'])->assertStatus(422)->assertJsonPath('problems', ['look_again']);
        [$other] = $this->connected($this->shape('shape_shop'), $this->ours, key: 'store-2');
        $this->say('put', "accounts/{$other->id}/storages/{$life['storages'][0]['id']}", [])->assertNotFound();
        $this->say('put', $at, $yes, as: $this->stranger, company: $this->theirs)->assertNotFound();
        self::assertSame(ConnectStorage::ASKED, ConnectStorage::query()->withoutLegalEntityScope()->sole()->state);

        $this->say('put', $at, $yes)->assertOk()->assertJsonPath('data.storages.0.state', 'approved');
        $this->say('put', $at, $yes)->assertStatus(422)->assertJsonPath('problems', ['decided_like_this']);
        self::assertContains('storage_approved', $this->linesOf($account));
        self::assertDatabaseHas('audit_logs', ['action' => 'enterprise.account.storage_approved', 'user_id' => $this->owner->id]);
        app(Due::class)->work();
        $run = $this->carry($run);
        self::assertSame('whole  2', $run->state.' '.$run->detail.' '.FabricCampaign::query()->withoutLegalEntityScope()->count());
        self::assertCount(1, $this->posts(), 'it was still the first report');

        // A yes that is taken back holds nothing any more.
        $this->say('put', $at, ['approve' => false, 'host' => self::CLOUD])->assertOk()->assertJsonPath('data.storages.0.state', 'taken_back');
        self::assertSame('storage_not_approved', $this->readOut(ConnectSource::query()->withoutLegalEntityScope()->find($run->connect_source_id), 'campaigns')['refused']?->detail);

        // The address is a key as long as it lives.
        $kept = json_encode([DB::table('connect_runs')->get(), DB::table('connect_storages')->get(), DB::table('connect_changes')->get(), DB::table('audit_logs')->get(), $logged]);
        self::assertStringNotContainsString('signature', (string) $kept);
        self::assertStringNotContainsString('/made/', (string) $kept);
    }

    #[Test]
    public function a_provider_that_names_another_storage_each_time_leaves_one_question_and_no_heap(): void
    {
        $stream = $this->reads('campaigns');
        $source = ConnectSource::query()->withoutLegalEntityScope()->find($stream->connect_source_id);

        foreach ([1, 2, 3] as $nth) {
            $this->provider($this->reports(), ['campaigns.waits' => [Http::response(['report' => ['state' => 'done', 'parts' => [['address' => "https://bucket-{$nth}.shape-cloud.example/x"]]]])]]);
            self::assertSame('storage_not_approved', $this->readOut($source, 'campaigns')['refused']?->detail);
        }

        self::assertSame('bucket-3.shape-cloud.example', ConnectStorage::query()->withoutLegalEntityScope()->sole()->host);
    }

    #[Test]
    public function whoever_says_yes_to_a_name_that_changed_meanwhile_is_told_to_look_again(): void
    {
        $source = $this->sourceOf('campaigns');
        $at = "accounts/{$source->connect_account_id}";
        $met = function (string $host) use ($source): void {
            $this->provider($this->reports(), ['campaigns.waits' => [Http::response(['report' => ['state' => 'done', 'parts' => [['address' => "https://{$host}/x"]]]])]]);
            $this->readOut($source, 'campaigns');
        };
        $met('bucket-1.shape-cloud.example');
        $seen = $this->say('get', "{$at}/life")->json('data.storages.0');
        $this->travel(1)->hours();
        $met('bucket-2.shape-cloud.example');

        $this->say('put', "{$at}/storages/{$seen['id']}", ['approve' => true, 'host' => $seen['host']])->assertStatus(422)->assertJsonPath('problems', ['look_again']);
        $now = $this->say('get', "{$at}/life")->json('data.storages');
        self::assertSame([['bucket-2.shape-cloud.example', 'asked']], array_map(static fn (array $one): array => [$one['host'], $one['state']], $now));
        self::assertNotSame($seen['seen_at'], $now[0]['seen_at'], 'when it was met is told of the name that stands there');
        $this->say('put', "{$at}/storages/{$now[0]['id']}", ['approve' => true, 'host' => $now[0]['host']])->assertOk();

        // One that was decided keeps its place; another name is a question of its own.
        $met('bucket-3.shape-cloud.example');
        self::assertSame(['bucket-2.shape-cloud.example' => 'approved', 'bucket-3.shape-cloud.example' => 'asked'], ConnectStorage::query()->withoutLegalEntityScope()->orderBy('host')->pluck('state', 'host')->all());
    }

    /** No reading helps one that waits for a word: not before the first, and not once a provider goes over to another storage. */
    #[Test]
    public function an_account_that_waits_for_a_yes_to_a_storage_says_so_and_names_the_step(): void
    {
        $asks = [AccountState::DEGRADED, 'storage_not_approved', 'decide_storage'];
        $stream = $this->reads('campaigns');
        $account = ConnectAccount::query()->withoutLegalEntityScope()->sole();
        $at = "accounts/{$account->id}";
        $does = function () use ($at): array {
            $its = $this->say('get', "{$at}/health")->assertOk()->json('data');

            return [$its['state']['code'], $its['why']['code'] ?? null, $its['next']['code'] ?? null];
        };
        $decide = function (bool $isApproved) use ($at): void {
            $one = $this->say('get', "{$at}/life")->json('data.storages.0');
            $this->say('put', "{$at}/storages/{$one['id']}", ['approve' => $isApproved, 'host' => $one['host']])->assertOk();
        };
        $this->provider($this->reports());
        $run = $this->carry($this->ask($stream));
        self::assertSame($asks, $does());
        self::assertSame(__('enterprise_runs.next.decide_storage', [], 'ar'), $this->say('get', "{$at}/health")->json('data.next.ar'));
        self::assertStringContainsString('storage', $this->say('get', "{$at}/health")->json('data.next.en'));

        // A no leaves it standing. After the yes nobody has to do anything any more.
        $this->travel(1)->minutes();
        $decide(false);
        self::assertSame($asks, $does());
        $decide(true);
        self::assertSame([AccountState::UNKNOWN, 'never', 'wait'], $does());
        app(Due::class)->work();
        self::assertSame(ConnectRun::WHOLE, $this->carry($run)->state);
        self::assertSame([AccountState::HEALTHY, null, null], $does());

        $this->provider($this->reports(), ['campaigns.waits' => [Http::response(['report' => ['state' => 'done', 'parts' => [['address' => 'https://moved.shape-cloud.example/x']]]])]]);
        $this->carry($this->ask($stream));

        foreach ([0, 30] as $hours) {
            $this->travel($hours)->hours();
            self::assertSame($asks, $does(), "after {$hours} hours");
        }

        // Of another account nothing is said by this.
        $other = $this->reads('campaigns', approved: true, key: 'store-2');
        self::assertSame('never', $this->say('get', 'accounts/'.$this->now($other)->connectSource->connect_account_id.'/health')->json('data.why.code'));
    }

    #[Test]
    public function one_that_failed_or_was_forgotten_is_ordered_once_more_and_then_it_is_said_why_it_stands(): void
    {
        foreach (['failed' => Http::response(['report' => ['state' => 'broken']]), 'forgotten' => Http::response(['message' => 'no such report'], 404)] as $how => $answer) {
            $stream = $this->reads('campaigns', approved: true, key: "store-{$how}");
            $this->provider($this->reports(), ['campaigns.waits' => [$answer]]);
            $run = $this->carry($this->ask($stream));
            self::assertSame([ConnectRun::FAILED, Refused::GONE, 'report_failed_twice'], [$run->state, $run->why, $run->detail], $how);
            self::assertSame(ConnectStream::STANDS, $this->now($stream)->state, $how);
            self::assertCount(2, $this->posts(), $how);

            // Once it was ordered anew, the second one is as good as the first.
            $second = $this->reads('campaigns', approved: true, key: "store-{$how}-2");
            $this->provider($this->reports(), ['campaigns.asks' => [Http::response(['report' => ['number' => 'rep-8']]), Http::response(['report' => ['number' => 'rep-9']])], 'campaigns.waits' => [$answer, self::fromFile($this->folder(), 'campaigns.waits', 1)]]);
            self::assertSame(ConnectRun::WHOLE, $this->carry($this->ask($second))->state, $how);
            self::assertStringContainsString('/reports/rep-9', array_values(array_filter($this->sent, static fn (Request $one): bool => str_contains($one->url(), '/reports/rep')))[1]->url(), $how);
        }
    }

    #[Test]
    public function one_that_is_never_ready_ends_after_the_time_its_manifest_gives_it(): void
    {
        $stream = $this->reads('campaigns', approved: true);
        $this->provider($this->reports(), ['campaigns.waits' => [Http::response(['report' => ['state' => 'queued']])]]);
        $from = now();
        $run = $this->carry($this->ask($stream), 300);
        self::assertSame([Refused::GONE, 'report_never_ready'], [$run->why, $run->detail]);
        self::assertEqualsWithDelta(4, $from->diffInHours(now(), true), 0.5);
        self::assertCount(1, $this->posts());
    }

    /** A reading that broke off goes on with the report it had. Where that was the second one, it begins with a new one. */
    #[Test]
    public function a_reading_that_broke_off_keeps_the_report_it_waited_for(): void
    {
        $place = ['from' => '2026-12-01T00:00:00Z', 'at' => ['made' => ['number' => 'rep-1', 'since' => 1, 'again' => false, 'done' => 5]], 'pages' => 1];
        self::assertSame(['number' => 'rep-1', 'since' => now()->getTimestamp(), 'again' => false, 'done' => 5], self::sorted(Making::goneOnFrom($place)['at']['made']));
        $place['at']['made']['again'] = true;
        self::assertSame(['from' => '2026-12-01T00:00:00Z'], Making::goneOnFrom($place));

        $stream = $this->reads('campaigns', approved: true);
        $this->provider($this->reports(), ['campaigns.waits' => [Http::response('oops', 500)]]);
        $run = $this->carry($this->ask($stream));
        self::assertSame([ConnectRun::FAILED, Refused::THEIR_FAULT], [$run->state, $run->why]);
        self::assertSame('rep-2', $run->cursor['at']['made']['number']);
        $this->provider($this->reports());
        $on = app(RunDesk::class)->goOnWhereItBroke($this->now($stream), $run->lane);
        self::assertNotNull($on);
        $this->travel(2)->hours();
        self::assertSame(ConnectRun::WHOLE, $this->carry($on)->state);
        self::assertSame([], $this->posts(), 'it was not ordered anew');
    }

    #[Test]
    public function whoever_tries_an_account_twice_orders_no_second_report(): void
    {
        $this->reads('campaigns', approved: true);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->sole();
        $this->provider($this->reports());
        $this->say('post', "accounts/{$account->id}/test", ['dataset' => 'campaigns'])->assertStatus(422)->assertJsonPath('problems', ['report_not_ready']);
        $this->say('post', "accounts/{$account->id}/test", ['dataset' => 'campaigns'])->assertOk()->assertJsonPath('page.taken', 2);
        self::assertCount(1, $this->posts());
    }

    #[Test]
    public function whoever_tries_an_account_again_after_the_yes_to_its_storage_gets_the_report_that_was_ordered_first(): void
    {
        $this->reads('campaigns');
        $account = ConnectAccount::query()->withoutLegalEntityScope()->sole();
        $this->provider($this->reports());
        $try = fn () => $this->say('post', "accounts/{$account->id}/test", ['dataset' => 'campaigns']);
        $try()->assertStatus(422)->assertJsonPath('problems', ['report_not_ready']);
        $try()->assertStatus(422)->assertJsonPath('problems', ['storage_not_approved']);
        $try()->assertStatus(422)->assertJsonPath('problems', ['storage_not_approved']);
        $one = $this->say('get', "accounts/{$account->id}/life")->json('data.storages.0');
        $this->say('put', "accounts/{$account->id}/storages/{$one['id']}", ['approve' => true, 'host' => $one['host']])->assertOk();
        $try()->assertOk()->assertJsonPath('page.taken', 2);
        self::assertCount(1, $this->posts());
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function tables(): array
    {
        $head = "Day,Campaign,Name,Spend,Shown,Clicks\n";
        $row = "2026-12-21,c-1,Winter,1.000,10,1\n";

        return [
            'as it was asked for' => [$head.$row, null],
            'without a row' => [$head, null],
            'with its sums under it' => [$head.$row."Total,,,1.000,10,1\n", null],
            'with nothing under its headings but its sums' => [$head."Total,,,0.000,0,0\n", null],
            'with its days in another form' => [$head.str_repeat("12/21/2026,c-1,Winter,900.000,10,1\n", 2), 'other_shape'],
            'with the hour in its days' => [$head."2026-12-21T00:00:00Z,c-1,Winter,900.000,10,1\n", 'other_shape'],
            'with a row that does not say its day' => [$head.$row.",c-2,Summer,50.000,10,1\n", 'other_shape'],
            'with one day in another form under the others' => [$head.$row."12/22/2026,c-1,Winter,900.000,10,1\n", 'other_shape'],
            'with a last line nobody described' => [$head.$row."Average,,,1.000,10,1\n", 'other_shape'],
            'with nothing in it, not even a heading' => ['', 'other_shape'],
            'with a column more' => ["Day,Campaign,Name,Spend,Shown,Clicks,New\n2026-12-21,c-1,Winter,1.000,10,1,x\n", null],
            'with a column less' => ["Day,Campaign,Name,Spend,Shown\n2026-12-21,c-1,Winter,1.000,10\n", 'other_columns'],
            'of a day before' => [$head.$row."2026-12-19,c-1,Winter,1.000,10,1\n", 'other_days'],
            'of a day to come' => [$head."2026-12-24,c-1,Winter,1.000,10,1\n".$row, 'other_days'],
            'with another table under its sums' => [$head.$row."Total,,,1.000,10,1\n".$row, 'other_shape'],
            'with a quotation mark that is never closed' => [$head."2026-12-21,c-1,\"Winter,1.000,10,1\n".$row, 'other_shape'],
        ];
    }

    #[Test]
    #[DataProvider('tables')]
    public function it_is_the_report_that_was_asked_for_or_none_of_it_is_taken(string $table, ?string $why): void
    {
        $source = $this->sourceOf('ad_days');
        $this->provider($this->reports(), ['ad_days.waits' => [self::fromFile($this->folder(), 'ad_days.waits', 2)], 'ad_days.lies_at' => [Http::response(self::zip(['report.csv' => $table]))]]);
        $read = $this->readOut($source, 'ad_days');
        self::assertSame($why, $read['refused']?->detail);
        $rows = array_sum(array_map(static fn (Page $page): int => count($page->rows), $read['pages']));
        self::assertSame($why === null ? substr_count($table, '2026-12-21') : 0, $rows);
    }

    /** The two that make a report name no line under their days: each row of theirs says its day, or none of it is taken. */
    #[Test]
    public function a_list_of_amazon_tells_the_day_of_each_row_and_one_with_nothing_in_it_is_still_a_list(): void
    {
        $manifest = Manifest::of(require resource_path('connect/amazon_ads.php'));
        $expected = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/amazon_ads/expected.json')), true);
        $source = $this->connected($manifest, $this->ours, [], key: $expected['@key'], currency: $expected['@currency'])[1];
        ConnectStorage::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $this->ours->id, 'connect_account_id' => $source->connect_account_id, 'host' => $expected['@storages'][0], 'state' => ConnectStorage::APPROVED, 'decided_by' => $this->owner->id, 'decided_at' => now()]);
        $rows = json_decode((string) gzdecode((string) file_get_contents(base_path('tests/Fixtures/connect/amazon_ads/ad_days.lies_at.gz'))), true);
        $day = static fn (mixed $told): string => (string) json_encode([['date.value' => $told] + $rows[0], $rows[0]]);

        foreach (['as it came' => [json_encode($rows), null], 'an empty list' => ['[]', null], 'nothing' => ['', 'empty'], 'spaces' => [" \n", 'empty'], 'no day' => [$day(null), 'other_shape'], 'another form' => [$day('20261222'), 'other_shape']] as $how => [$text, $why]) {
            $this->provider($manifest, ['ad_days.lies_at' => [Http::response(gzencode((string) $text))]]);
            $read = $this->readOut($source, 'ad_days');
            self::assertSame($why, $read['refused']?->detail, $how);
            self::assertSame($why === null ? 1 : 0, count($read['pages']), $how);
        }
    }

    #[Test]
    public function the_days_are_put_into_the_question_and_one_that_is_ready_without_an_address_told_nothing(): void
    {
        $source = $this->sourceOf('ad_days');
        $this->provider($this->reports(), ['ad_days.waits' => [Http::response(['report' => ['state' => 'done', 'address' => null]])]]);
        $read = $this->readOut($source, 'ad_days');
        self::assertNull($read['refused']);
        self::assertSame([[]], array_map(static fn (Page $page): array => $page->rows, $read['pages']));
        self::assertSame(['of' => 'days', 'from' => ['y' => 2026, 'm' => 12, 'd' => 20], 'to' => '2026-12-23'], json_decode($this->sent[0]->body(), true));

        // Where the manifest does not say that this may be, it is no answer. Neither is one part of several.
        $source = $this->sourceOf('campaigns');

        foreach ([[], [['address' => 'https://'.self::CLOUD.'/1'], ['address' => 'https://'.self::CLOUD.'/2']]] as $parts) {
            $this->provider($this->reports(), ['campaigns.waits' => [Http::response(['report' => ['state' => 'done', 'parts' => $parts]])]]);
            self::assertSame('other_shape', $this->readOut($source, 'campaigns')['refused']?->detail);
        }
    }

    #[Test]
    public function a_place_that_leads_inside_is_not_asked_and_a_packed_file_holds_one_report(): void
    {
        $source = $this->sourceOf('ad_days');
        $ready = ['ad_days.waits' => [self::fromFile($this->folder(), 'ad_days.waits', 2)]];
        $this->leadsTo['files.shape-reports.example'] = ['93.184.216.34', '10.0.0.8'];
        $this->provider($this->reports(), $ready);
        $refused = $this->readOut($source, 'ad_days')['refused'];
        self::assertSame(Refused::NOT_ASKED, $refused?->why);
        self::assertSame([], array_filter($this->sent, static fn (Request $one): bool => str_contains($one->url(), 'files.')));

        $this->leadsTo = [];
        $this->provider($this->reports(), $ready + ['ad_days.lies_at' => [Http::response(self::zip(['one.csv' => 'a', 'two.csv' => 'b']))]]);
        self::assertSame('other_shape', $this->readOut($source, 'ad_days')['refused']?->detail);
    }

    /** Longer than one page and longer than what is read at once: told in parts, and passed over up to where it was told. */
    #[Test]
    public function a_long_report_is_told_in_parts_and_goes_on_behind_what_was_told(): void
    {
        $source = $this->sourceOf('campaigns', approved: true);
        $rows = array_map(static fn (int $nth): array => ['campaign.id' => "c-{$nth}", 'campaign.name' => 'A name with } and " and \\ '.str_repeat('ا', $nth % 40), 'state' => 'active', 'more' => ['in' => [$nth]]], range(1, 2_500));

        foreach (['one on each line' => implode("\n", array_map(json_encode(...), $rows)), 'a list' => json_encode($rows, JSON_PRETTY_PRINT)] as $how => $text) {
            $this->provider($this->reports(), ['campaigns.lies_at' => [Http::response(gzencode((string) $text))]]);
            $pages = $this->readOut($source, 'campaigns')['pages'];
            self::assertSame([1_000, 1_000, 500], array_map(static fn (Page $page): int => count($page->rows), $pages), $how);
            self::assertSame($rows[2_499]['campaign.name'], $pages[2]->rows[499]->values['name'], $how);

            $on = $this->readOut($source, 'campaigns', new Wanted('incremental', cursor: $pages[0]->cursor))['pages'];
            self::assertSame([1_000, 500], array_map(static fn (Page $page): int => count($page->rows), $on), $how);
            self::assertSame('c-1001', $on[0]->rows[0]->key, $how);
        }

        // Cut before it was packed, its end is missing and nothing packed says so.
        $this->provider($this->reports(), ['campaigns.lies_at' => [Http::response(gzencode(substr((string) json_encode($rows), 0, -1)))]]);
        self::assertSame(['cut_off', []], [($read = $this->readOut($source, 'campaigns'))['refused']?->detail, $read['pages']]);
    }

    #[Test]
    public function a_manifest_says_all_three_steps_and_names_no_pattern_for_a_storage(): void
    {
        $told = require base_path('tests/Fixtures/connect/_shape/shape_reports.php');
        self::assertSame([], ManifestCheck::problems($told));
        $with = static function (string $place, mixed $value) use ($told): array {
            data_set($told, "datasets.ad_days.{$place}", $value);

            return array_column(ManifestCheck::problems($told), 'why');
        };
        $lies = $told['datasets']['ad_days']['made']['lies_at'];

        foreach ([
            'made.asks.ask.reading' => ['It is fine.', 'post_without_proof'], 'made.asks.number' => [null, 'not_a_place'], 'made.waits.ask.path' => ['/v1/reports/last', 'report_nowhere'],
            'made.waits.failed' => [[], 'missing'], 'made.waits.works' => [['done'], 'unknown_word'], 'made.waits.again_after' => [1, 'out_of_bounds'], 'made.waits.most_minutes' => [100_000, 'out_of_bounds'],
            'made.lies_at' => [['storage' => ['*.shape-reports.example' => 'https://docs.shape-reports.example/reports']] + $lies, 'not_a_host'],
            'made.lies_at.storage' => [['files.shape-reports.example' => 'somebody said so'], 'storage_without_proof'], 'made.lies_at.columns' => [[], 'missing'], 'made.lies_at.day' => ['Date', 'unknown_field'], 'made.lies_at.below' => [['12/'], 'out_of_bounds'],
            'made.lies_at.most_times' => [1_000, 'out_of_bounds'], 'made.lies_at.packed' => ['rar', 'unknown_word'], 'made.more' => [1, 'unknown_word'], 'pages' => [['kind' => 'none'], 'not_with_a_report'],
        ] as $place => [$value, $why]) {
            self::assertContains($why, $with($place, $value), $place);
        }
    }

    private function reports(): Manifest
    {
        return $this->shape('shape_reports');
    }

    private function folder(): string
    {
        return base_path('tests/Fixtures/connect/_shape/shape_reports');
    }

    /** The source of an account that reads, whether or not somebody said yes to where its lists lie. */
    private function sourceOf(string $dataset, bool $approved = false, string $key = 'store-1'): ConnectSource
    {
        return ConnectSource::query()->withoutLegalEntityScope()->findOrFail($this->reads($dataset, $approved, $key)->connect_source_id);
    }

    private function reads(string $dataset, bool $approved = false, string $key = 'store-1'): ConnectStream
    {
        $this->reading = $dataset;
        [$source, $stream] = $this->readFrom($this->ours, 'shape_reports', $dataset, key: $key);
        $approved && ConnectStorage::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $this->ours->id, 'connect_account_id' => $source->connect_account_id, 'host' => self::CLOUD, 'state' => ConnectStorage::APPROVED, 'decided_by' => $this->owner->id, 'decided_at' => now()]);

        return $stream;
    }

    private function ask(ConnectStream $stream): ConnectRun
    {
        return app(RunDesk::class)->ask($this->now($stream), Taking::INCREMENTAL);
    }

    /** @return list<Request> */
    private function posts(): array
    {
        return array_values(array_filter($this->sent, static fn (Request $one): bool => $one->method() === 'POST'));
    }

    /** @return \ArrayObject<int, string> */
    private function logged(): \ArrayObject
    {
        $all = new \ArrayObject;
        Log::listen(static fn ($line) => $all->append((string) json_encode([$line->message, $line->context])));

        return $all;
    }

    /** @param  array<string, string>  $files */
    private static function zip(array $files): string
    {
        $at = (string) tempnam(sys_get_temp_dir(), 'made');
        $zip = new \ZipArchive;
        $zip->open($at, \ZipArchive::OVERWRITE);
        array_walk($files, static fn (string $text, string $name) => $zip->addFromString($name, $text));
        $zip->close();

        return tap((string) file_get_contents($at), static fn () => unlink($at));
    }

    /**
     * @param  array<string, mixed>  $stands
     * @return array<string, mixed>
     */
    private static function sorted(array $stands): array
    {
        return array_replace(['number' => null, 'since' => null, 'again' => null, 'done' => null], $stands);
    }
}
