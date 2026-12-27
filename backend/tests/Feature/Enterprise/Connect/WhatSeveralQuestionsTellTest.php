<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Fabric\Contracts\Row;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/**
 * Words of a manifest for what advertising platforms tell in pieces: three lists that are one, claims asked for apart
 * from what was spent, claims in columns beside each other, and days that may still change.
 */
final class WhatSeveralQuestionsTellTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    private const READS = 'It counts and changes nothing: https://docs.shape-ads.example/report';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00:00'));
        $this->openTheEnterprise();
        $this->openTheWire();
    }

    /** @return array{0: Manifest, 1: ConnectSource} the invented platform, told in another way */
    private function told(string $dataset, array $told): array
    {
        $manifest = require base_path('tests/Fixtures/connect/_shape/shape_ads.php');
        $manifest['datasets'][$dataset] = $told + $manifest['datasets'][$dataset];
        self::assertSame([], ManifestCheck::problems($manifest));
        $manifest = Manifest::of($manifest);
        $this->app->instance(Manifests::class, new Manifests([new class($manifest->told) implements GivesManifests
        {
            public function __construct(private readonly array $one) {}

            public function origin(): string
            {
                return ConnectAccount::SHIPPED;
            }

            public function all(?int $company = null): array
            {
                return [$this->one];
            }

            public function find(string $provider, ?int $version, int $company): ?array
            {
                return $provider === $this->one['key'] ? $this->one : null;
            }
        }]));

        return [$manifest, $this->connected($manifest, $this->ours)[1]];
    }

    /** @return array{0: Manifest, 1: ConnectSource} */
    private function inThreeLists(): array
    {
        $list = static fn (string $what, array $map): array => ['ask' => ['path' => "/v9/accounts/{source}/{$what}", 'query' => ['after' => '{cursor}']], 'map' => ['key' => 'id', 'name' => 'name', 'state' => ['status', 'one_of' => ['active' => 'on']]] + $map];

        return $this->told('campaigns', ['parts' => [
            'sets' => $list('sets', ['level' => ['is' => 'set'], 'campaign_key' => 'campaign']),
            'ads' => $list('ads', ['level' => ['is' => 'ad'], 'campaign_key' => 'campaign', 'parent_key' => 'set']),
        ]]);
    }

    private static function one(string $id, ?string $after = null, array $more = []): mixed
    {
        return Http::response(['data' => [['id' => $id, 'name' => "Name of {$id}", 'status' => 'active', 'countries' => ['KW'], 'budget_cents' => 100] + $more], 'paging' => ['after' => $after]]);
    }

    #[Test]
    public function campaigns_sets_and_ads_are_one_list_that_is_whole_only_with_the_last_of_them(): void
    {
        [$manifest, $source] = $this->inThreeLists();
        $this->provider($manifest, ['campaigns' => [self::one('c1', 'k2'), self::one('c2')], 'campaigns.sets' => [self::one('s1', null, ['campaign' => 'c1'])], 'campaigns.ads' => [self::one('a1', 'k2', ['campaign' => 'c1', 'set' => 's1']), self::one('a2', null, ['campaign' => 'c1', 'set' => 's1'])]]);
        $read = $this->readOut($source, 'campaigns');

        self::assertNull($read['refused']);
        self::assertSame([false, false, false, false, true], array_column($read['pages'], 'isLast'));
        $rows = array_merge(...array_column($read['pages'], 'rows'));
        self::assertSame([['c1', 'campaign'], ['c2', 'campaign'], ['s1', 'set'], ['a1', 'ad'], ['a2', 'ad']], array_map(static fn (Row $row): array => [$row->key, $row->values['level']], $rows));
        self::assertSame('s1', $rows[3]->values['parent_key']);
        self::assertArrayNotHasKey('budget_day', $rows[2]->values, 'a set was read by the map of a campaign');
    }

    #[Test]
    public function whoever_goes_on_later_goes_on_in_the_same_list_and_at_the_same_page(): void
    {
        [$manifest, $source] = $this->inThreeLists();
        $answers = ['campaigns' => [self::one('c1')], 'campaigns.sets' => [self::one('s1')], 'campaigns.ads' => [self::one('a1', 'k2'), self::one('a2')]];
        $this->provider($manifest, $answers);
        $pages = $this->readOut($source, 'campaigns')['pages'];
        self::assertSame(['part' => 1], $pages[0]->cursor);
        self::assertSame(2, $pages[2]->cursor['part']);

        $this->provider($manifest, ['campaigns.ads' => [self::one('a2')]] + $answers);
        $read = $this->readOut($source, 'campaigns', new Wanted('incremental', cursor: $pages[2]->cursor));
        self::assertSame(['a2'], array_map(static fn (Row $row): string => $row->key, $read['pages'][0]->rows));
        self::assertTrue($read['pages'][0]->isLast);
        self::assertStringContainsString('after=k2', $this->sent[array_key_last($this->sent)]->url());

        $this->provider($manifest, $answers);
        self::assertSame(['s1', 'a1'], array_slice(array_map(static fn (Row $row): string => $row->key, array_merge(...array_column($this->readOut($source, 'campaigns', new Wanted('incremental', cursor: ['part' => 1]))['pages'], 'rows'))), 0, 2));
    }

    #[Test]
    public function a_later_list_that_is_refused_leaves_the_whole_unfinished(): void
    {
        [$manifest, $source] = $this->inThreeLists();
        $this->provider($manifest, ['campaigns' => [self::one('c1')], 'campaigns.sets' => [Http::response(['message' => 'no'], 403)]]);
        $read = $this->readOut($source, 'campaigns');

        self::assertSame(Refused::NOT_ALLOWED, $read['refused']?->why);
        self::assertSame([false], array_column($read['pages'], 'isLast'));
    }

    /** @return array{0: Manifest, 1: ConnectSource} */
    private function withClaimsAskedApart(): array
    {
        return $this->told('ad_days', [
            'beside' => ['claims' => [
                'method' => 'POST', 'path' => '/v9/accounts/{source}/report', 'reading' => self::READS, 'body' => ['from' => '{since}', 'to' => '{until}', 'level' => 'claims', 'after' => '{cursor}'],
                'pages' => ['kind' => 'cursor', 'next' => 'paging.after', 'more' => 'paging.has_more'], 'rows' => 'data', 'on' => ['day' => 'on', 'campaign.id' => 'of'],
            ]],
            'with' => ['ad_claims' => ['rows' => '@claims', 'map' => ['key' => ['nth'], 'action' => ['kind', 'one_of' => ['purchase' => 'purchase', 'lead' => 'lead']], 'number' => 'number', 'value' => ['worth_micros', 'money:micro']]]],
        ]);
    }

    private static function days(array $rows, ?string $after = null): mixed
    {
        return Http::response(['data' => $rows, 'paging' => ['after' => $after, 'has_more' => $after !== null]]);
    }

    private static function day(string $day, string $campaign): array
    {
        return ['day' => $day, 'campaign' => ['id' => $campaign], 'metrics' => ['cost_micros' => 1_000_000, 'shown' => 1, 'clicks' => 1]];
    }

    #[Test]
    public function what_another_question_tells_of_the_same_days_stands_beside_them_to_its_last_page(): void
    {
        [$manifest, $source] = $this->withClaimsAskedApart();
        $claim = static fn (string $day, string $campaign, string $kind, int $number): array => ['on' => $day, 'of' => $campaign, 'kind' => $kind, 'number' => $number, 'worth_micros' => $number * 2_500_000];
        $this->provider($manifest, [
            'ad_days' => [self::days([self::day('2026-12-21', 'c1'), self::day('2026-12-21', 'c2')], 'k2'), self::days([self::day('2026-12-22', 'c1')])],
            'ad_days.claims' => [self::days([$claim('2026-12-21', 'c1', 'purchase', 3), $claim('2026-12-22', 'c1', 'lead', 1)], 'k2'), self::days([$claim('2026-12-21', 'c1', 'lead', 7)])],
        ]);
        $read = $this->readOut($source, 'ad_days');

        self::assertNull($read['refused']);
        $claims = [];

        foreach (array_merge(...array_column($read['pages'], 'rows')) as $row) {
            $claims[$row->key] = array_map(static fn (array $one): array => [$one['action'], $one['number'], $one['value']], $row->children['ad_claims']);
        }

        self::assertSame(['2026-12-21|c1' => [['purchase', '3', '7.500000'], ['lead', '7', '17.500000']], '2026-12-21|c2' => [], '2026-12-22|c1' => [['lead', '1', '2.500000']]], $claims);
        // Once for the span, with its two pages, however many pages the days have.
        self::assertCount(4, array_filter($this->sent, static fn ($request): bool => str_contains($request->url(), '/report')));
    }

    #[Test]
    public function days_whose_claims_were_refused_are_not_taken_as_days_without_any(): void
    {
        [$manifest, $source] = $this->withClaimsAskedApart();
        $this->provider($manifest, ['ad_days' => [self::days([self::day('2026-12-21', 'c1')])], 'ad_days.claims' => [Http::response([], 429)]]);
        $read = $this->readOut($source, 'ad_days');

        self::assertSame(Refused::TOO_FAST, $read['refused']?->why);
        self::assertSame([], $read['pages']);
    }

    #[Test]
    public function claims_in_columns_are_as_many_as_were_told_and_a_nought_is_one_of_them(): void
    {
        $claim = static fn (string $action, string $window): array => ['key' => ['is' => "{$action}.{$window}"], 'action' => ['is' => $action], 'window' => ['is' => $window], 'number' => "metrics.{$action}_{$window}", 'value' => ["metrics.{$action}_{$window}_value", 'money:micro']];
        [$manifest, $source] = $this->told('ad_days', ['with' => ['ad_claims' => ['each' => [$claim('purchase', '7d'), $claim('purchase', '1d'), $claim('lead', '7d')]]]]);
        $row = self::day('2026-12-21', 'c1');
        $row['metrics'] += ['purchase_7d' => 4, 'purchase_7d_value' => 9_000_000, 'purchase_1d' => 0, 'purchase_1d_value' => 0, 'lead_7d' => null];
        $this->provider($manifest, ['ad_days' => [self::days([$row])]]);
        $read = $this->readOut($source, 'ad_days');

        self::assertSame([['purchase', '7d', '4', '9.000000'], ['purchase', '1d', '0', '0.000000']], array_map(static fn (array $one): array => [$one['action'], $one['window'], $one['number'], $one['value']], $read['pages'][0]->rows[0]->children['ad_claims']));
        // A column that is there and empty is not missing, and one that is not there is told.
        self::assertSame(['ad_claims.metrics.lead_7d_value'], $read['pages'][0]->missing);

        $this->provider($manifest, ['ad_days' => [self::days([self::day('2026-12-21', 'c1')])]]);
        self::assertSame([], $this->readOut($source, 'ad_days')['pages'][0]->rows[0]->children['ad_claims'], 'an earlier claim would stay for ever');
    }

    #[Test]
    public function a_day_is_final_by_the_clock_of_the_account_and_not_before_its_days_are_over(): void
    {
        $map = (require base_path('tests/Fixtures/connect/_shape/shape_ads.php'))['datasets']['ad_days']['map'];
        [$manifest, $source] = $this->told('ad_days', ['by' => ['kind' => 'day', 'overlap_days' => 29], 'map' => $map + ['is_final' => ['day', 'older_than' => 28]]]);
        $final = function (string $now, string $zone) use ($manifest, $source): array {
            $this->travelTo(CarbonImmutable::parse($now));
            $source->update(['zone' => $zone]);
            $this->provider($manifest, ['ad_days' => [self::days([self::day('2026-11-23', 'c1'), self::day('2026-11-24', 'c1'), self::day('2026-11-25', 'c1')])]]);

            return array_map(static fn (Row $row): bool => $row->values['is_final'], $this->readOut($source, 'ad_days')['pages'][0]->rows);
        };

        // At three in the morning it is still the day before in New York.
        self::assertSame([true, false, false], $final('2026-12-23 03:00:00', 'America/New_York'));
        // The twenty-eighth day after the twenty-fourth of November is the twenty-second of December: over on the twenty-third.
        self::assertSame([true, true, false], $final('2026-12-23 12:00:00', 'UTC'));
        // At eleven in the evening it is the next day in Kuwait already.
        self::assertSame([true, true, true], $final('2026-12-23 23:00:00', 'Asia/Kuwait'));
    }

    #[Test]
    public function what_these_words_cannot_say_is_refused_before_anybody_asks(): void
    {
        $shape = require base_path('tests/Fixtures/connect/_shape/shape_ads.php');
        $why = static function (string $dataset, array $told) use ($shape): array {
            $shape['datasets'][$dataset] = array_replace_recursive($shape['datasets'][$dataset], $told);

            return array_map(static fn (array $one): string => $one['at'].' '.$one['why'], ManifestCheck::problems($shape));
        };

        // The end of the first list of days would be taken for the end of all.
        self::assertContains('datasets.ad_days.parts.more not_a_key', $why('ad_days', ['parts' => ['more' => ['rows' => 'data']]]));
        // A question in a part is held to the same rules as every other.
        self::assertContains('datasets.campaigns.parts.sets.ask.path post_not_known_to_read', $why('campaigns', ['parts' => ['sets' => ['ask' => ['method' => 'POST', 'path' => '/v9/sets', 'reading' => self::READS, 'body' => []]]]]));
        self::assertContains('datasets.ad_days.beside.claims.path path_changes', $why('ad_days', ['beside' => ['claims' => ['path' => '/v9/campaigns/delete', 'rows' => 'data', 'on' => ['day' => 'day']]]]));
        self::assertContains('datasets.ad_days.beside.claims.on not_a_place', $why('ad_days', ['beside' => ['claims' => ['path' => '/v9/claims', 'rows' => 'data']]]));
        self::assertContains('datasets.ad_days.map.is_final wrong_kind', $why('ad_days', ['map' => ['is_final' => ['day', 'older_than' => 0]]]));
        // Read for the last time on its twenty-eighth day, it would never be told final.
        self::assertContains('datasets.ad_days.map.is_final never_said', $why('ad_days', ['by' => ['overlap_days' => 28], 'map' => ['is_final' => ['day', 'older_than' => 28]]]));
        self::assertContains('datasets.ad_days.map.shown wrong_kind', $why('ad_days', ['map' => ['shown' => ['day', 'older_than' => 28]]]));
        self::assertContains('datasets.campaigns.map.budget_day wrong_kind', $why('campaigns', ['map' => ['budget_day' => ['budget_cents', 'money:100', 'places' => ['BHD' => 2]]]]));
        self::assertContains('datasets.ad_days.with.ad_claims.rows unknown_word', $why('ad_days', ['with' => ['ad_claims' => ['each' => [['key' => ['nth'], 'action' => ['is' => 'lead']]]]]]));
    }
}
