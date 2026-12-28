<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Adapters\Shapes\AppleAds;
use App\Domain\Connect\Adapters\Shapes\Landing;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Fabric\Contracts\Row;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** What advertising, the web and the search tell in a way of their own, and what must never be asked for or added up. */
final class WhatAdvertisingSaysTest extends TestCase
{
    use FilesWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    private const PROVIDERS = ['meta_ads', 'google_ads', 'snapchat_ads', 'ga4', 'search_console', 'apple_ads', 'microsoft_ads', 'amazon_ads', 'own_marketing'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        Storage::fake(config('premier.exports.disk', 'local'));
        $this->openTheEnterprise();
        $this->openTheWire(clockGoesOn: true);
    }

    /** @return iterable<string, array{string}> */
    public static function providers(): iterable
    {
        foreach (self::PROVIDERS as $one) {
            yield $one => [$one];
        }
    }

    /** Where the provider knows no right that only reads, the person is told so in both languages, and how to make one. */
    #[Test]
    #[DataProvider('providers')]
    public function no_right_to_change_a_campaign_is_asked_for_in_silence(string $provider): void
    {
        $auth = $this->manifest($provider)->auth;
        $wide = array_filter($auth['reads'], static fn (string $one): bool => ! preg_match('/read|analytics\.readonly|webmasters\.readonly/', $one));

        self::assertTrue($wide === [] || trim(($auth['wide']['en'] ?? '')) !== '' && trim($auth['wide']['ar'] ?? '') !== '', $provider.' asks for '.implode(', ', $wide));
        self::assertSame([], array_intersect($auth['reads'], $auth['refuses'] ?? []));
    }

    /** Names of audiences and lists name people. They are neither asked for nor taken, and no reach is added over days. */
    #[Test]
    #[DataProvider('providers')]
    public function nobody_is_asked_for_by_name(string $provider): void
    {
        $told = $this->manifest($provider)->told;
        $asked = strtolower((string) json_encode(array_map(static fn (array $one): array => array_intersect_key($one, array_flip(['ask', 'map', 'with', 'parts', 'beside'])), $told['datasets'])));

        foreach (['custom_audience', 'customaudience', 'targeting', 'user_list', 'userid', 'user_id', 'clientid', 'recipient', 'email_address', 'subscriber'] as $word) {
            self::assertStringNotContainsString($word, $asked, "{$provider} asks for {$word}");
        }
    }

    /** What came from a click stands before what was only seen, and says of itself that figures are made of it. */
    #[Test]
    public function a_click_is_counted_before_a_view_and_never_with_it(): void
    {
        foreach (['meta_ads' => ['7d_click', '1d_view'], 'apple_ads' => ['tap', 'view']] as $provider => $ways) {
            $of = $provider === 'meta_ads' ? 'window' : 'model';
            $claims = array_merge(...array_map(static fn (Row $one): array => $one->children['ad_claims'] ?? [], $this->rowsOf($provider, 'ad_days', $provider === 'apple_ads' ? '555123456' : null)));
            $seen = array_values(array_unique(array_filter(array_map(static fn (array $one): ?string => $one[$of] ?? null, $claims))));
            self::assertSame($ways, $seen, $provider);
            self::assertSame([$ways[0]], array_values(array_unique(array_column(array_filter($claims, static fn (array $one): bool => $one['is_counted']), $of))), $provider);
        }
    }

    /** A day of an account is a day where the account lives. Asked by the clock of the server, its evening is missing. */
    #[Test]
    public function a_day_begins_at_midnight_of_the_account(): void
    {
        $this->rowsOf('snapchat_ads', 'ad_days');
        $asked = array_values(array_filter(array_map(static fn (Request $one): string => $one->url(), $this->sent), static fn (string $one): bool => str_contains($one, '/stats?')));
        parse_str((string) parse_url($asked[0], PHP_URL_QUERY), $query);
        self::assertStringEndsWith('T00:00:00.000+03:00', $query['start_time']);
        self::assertSame('2026-12-24T00:00:00.000+03:00', $query['end_time'], 'the end is the first moment that does not belong to it any more');
    }

    /** For a single day Apple tells a sum and not the day. It is no row without a day, and it is not lost in silence. */
    #[Test]
    public function a_campaign_without_its_days_goes_on_to_be_refused(): void
    {
        $told = ['metadata' => ['id' => 71], 'totalMetrics' => ['taps' => 4]];
        self::assertSame([$told], (new AppleAds)->shape('ad_days', $told));
        self::assertSame([], (new AppleAds)->shape('ad_days', ['metadata' => ['id' => 71], 'granularMetrics' => []]));
    }

    /** Behind the question mark stand the numbers of clicks and of people. Only the way to the page is kept. */
    #[Test]
    public function of_an_address_only_the_way_is_kept(): void
    {
        self::assertSame('/winter/oud', Landing::path('https://shop.example/winter/oud?fbclid=IwAR0x&email=somebody%40invented.example#top'));
        self::assertSame('/', Landing::path('https://shop.example'));
        self::assertNull(Landing::path('javascript:alert(1)'));
        self::assertNull(Landing::path(['https://shop.example/a']));
    }

    /** The page handed to whoever looks after such a system shows what is really read, and no place for a person. */
    #[Test]
    public function the_page_about_marketing_of_ones_own_shows_what_is_read(): void
    {
        preg_match_all('/```json\n(.*?)\n```/s', (string) file_get_contents(base_path('../docs/v7/data/OWN_MARKETING.md')), $shown);
        [$who, $campaigns, $days, $visits] = array_map(static fn (string $one): array => json_decode($one, true, flags: JSON_THROW_ON_ERROR), $shown[1]);
        $file = static fn (string $one): array => json_decode((string) file_get_contents(base_path("tests/Fixtures/connect/own_marketing/{$one}.json")), true);
        $day = array_diff_key($file('ad_days-2')['days'][0], ['recipients' => null]);

        self::assertSame([$file('probe'), $file('campaigns-1'), $file('web_days-1')], [$who, $campaigns, $visits]);
        self::assertSame([...$file('ad_days-1')['days'], $day], $days['days']);

        $told = require resource_path('connect/own_marketing.php');
        self::assertSame($told, json_decode((string) json_encode($told), true), 'data and nothing but data');
        self::assertSame([], ManifestCheck::problems($told));
    }

    /** A programme that tells whom it wrote to is read all the same, and the people stay outside. */
    #[Test]
    public function people_in_an_answer_are_not_taken(): void
    {
        $rows = $this->rowsOf('own_marketing', 'ad_days');
        self::assertCount(2, $rows);
        self::assertStringNotContainsString('nobody@', serialize($rows));
    }

    /** The table an account hands out by hand is understood without a word from anybody, and what it does not know is left. */
    #[Test]
    public function the_report_of_an_account_is_read_from_a_file(): void
    {
        $source = $this->fileSource($this->ours, 'ad_account', 'Invented ad account');
        $import = $this->bring($source, 'report.csv', "Date,Campaign name,Country,Cost,Impressions,Clicks,Complete payment,Purchase value,Email\n2026-12-21,Winter,KW,12.500,4100,96,3,41.250,somebody@invented.example\n2026-12-22,Winter,KW,9.250,3000,70,0,0,\n2026-12-22,Oud,SA,1.000,90,2,,,\n");
        self::assertSame('ad_report', $import->kind);
        $this->takeFile($source, $this->readAsProposed($source, $import, ['amounts' => 'point']));

        self::assertSame(
            [['2026-12-21', 'Winter', '12.500000', 4100, 96, 'KWD'], ['2026-12-22', 'Winter', '9.250000', 3000, 70, 'KWD'], ['2026-12-22', 'Oud', '1.000000', 90, 2, 'KWD']],
            array_map(static fn (object $one): array => [$one->on_day, $one->campaign_key, $one->spend, $one->shown, $one->clicks, $one->currency], $this->standing($source, 'ad_days')),
        );
        self::assertStringNotContainsString('somebody@', (string) json_encode($this->standing($source, 'ad_days')));
        self::assertSame([['purchase', 3.0, 41.25], ['purchase', 0.0, 0.0]], DB::table('fabric_ad_claims')->where('legal_entity_id', $this->ours->id)->orderBy('id')->get()->map(static fn (object $one): array => [$one->action, (float) $one->number, (float) $one->value])->all());
    }

    /** The same days in a later report change what stands. They are not spent twice, and neither is the total at the end. */
    #[Test]
    public function a_day_brought_in_again_is_changed_and_a_total_is_no_day(): void
    {
        $source = $this->fileSource($this->ours, 'ad_account', 'Invented ad account');
        $head = "Date,Campaign name,Cost,Impressions,Clicks,Complete payment\n";
        $this->takeFile($source, $this->readAsProposed($source, $this->bring($source, 'one.csv', $head."2026-12-22,Winter,9.250,3000,70,1\n"), ['amounts' => 'point']));
        $import = $this->bring($source, 'two.csv', $head."2026-12-22,Winter,9.500,3100,72,2\n2026-12-23,Winter,1.250,400,9,0\nTotal,,10.750,3500,81,2\n");
        self::assertSame([4], array_values(array_unique(array_column($import->found['seen']['lines'], 'line'))));
        $this->takeFile($source, $import);
        self::assertSame([['2026-12-22', '9.500000'], ['2026-12-23', '1.250000']], array_map(static fn (object $one): array => [$one->on_day, $one->spend], $this->standing($source, 'ad_days')));
        self::assertSame([2.0, 0.0], DB::table('fabric_ad_claims')->where('legal_entity_id', $this->ours->id)->orderBy('id')->get()->map(static fn (object $one): float => (float) $one->number)->all());
    }

    #[Test]
    public function visits_are_read_from_a_file(): void
    {
        $source = $this->fileSource($this->ours, 'web_property', 'Invented site');
        $import = $this->bring($source, 'visits.csv', "Date,Session source,Session medium,Session campaign,Sessions,Total users,Purchases,Purchase revenue\n2026-12-22,google,cpc,Winter,120,101,5,88.125\n");
        self::assertSame('web_report', $import->kind);
        $this->takeFile($source, $this->readAsProposed($source, $import, ['amounts' => 'point']));
        self::assertSame([['google', 'cpc', 'Winter', 120, 101, 5]], array_map(static fn (object $one): array => [$one->source, $one->medium, $one->campaign, $one->visits, $one->people, $one->purchases], $this->standing($source, 'web_days')));
    }

    private function manifest(string $provider): Manifest
    {
        return Manifest::of(require resource_path("connect/{$provider}.php"));
    }

    /** @return list<Row> */
    private function rowsOf(string $provider, string $dataset, ?string $key = null): array
    {
        $manifest = $this->manifest($provider);
        $expected = json_decode((string) file_get_contents(base_path("tests/Fixtures/connect/{$provider}/expected.json")), true);
        $source = $this->connected($manifest, $this->ours, $expected['@settings'] ?? [], key: $key ?? $expected['@key'], currency: $expected['@currency'])[1];
        $source->forceFill(['zone' => $expected['@zone']])->save();
        $this->provider($manifest);
        $read = $this->readOut($source, $dataset);
        self::assertNull($read['refused'], (string) $read['refused']?->detail);

        return array_merge(...array_map(static fn (Page $one): array => $one->rows, $read['pages']));
    }
}
