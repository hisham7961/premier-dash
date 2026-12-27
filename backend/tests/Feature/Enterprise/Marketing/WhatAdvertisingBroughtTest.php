<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Marketing;

use App\Domain\Access\Permissions as P;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** The pages that open first: what was spent, what was sold beside it, and a budget that was moved up and down. */
final class WhatAdvertisingBroughtTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE]);
        $this->everythingIsReadSince('2026-04-01');
    }

    /** The example of the specification: 50,000 at a return of four and a margin of 45 leaves 40,000, and pays from 2.222 on. */
    #[Test]
    public function what_is_left_after_advertising_takes_every_cost_once(): void
    {
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-10', ['spend' => '5000', 'orders' => 2, 'value' => '30000']);
        $this->sold($at['store'], '2026-05-01', '2026-05-10', 2, '10000', ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'BOX', 'quantity' => 1, 'unit_price' => '10000', 'total' => '10000', 'cost' => '5500']]]]);

        $told = $this->page('overview', by: $this->owner)['blocks'];

        $this->assertSame(['ad_spend' => '50000.000', 'store_sales' => '200000.000'], [
            'ad_spend' => self::tiles($told['spent'])['ad_spend'], 'store_sales' => self::tiles($told['beside'])['store_sales'],
        ]);
        $this->assertSame('4', self::plain(self::tiles($told['beside'])['marketing_efficiency']));
        $this->assertSame('40000.000', self::short($told['left']['to']['value']));
        $this->assertSame(['45', '2.222', '4', '4500.000'], array_map(static fn (?string $one): string => self::plain(mb_substr((string) $one, 0, 8) === '2.222222' ? '2.222' : $one), array_values(self::tiles($told['pays']))));
        // The platform claims 300,000 for itself. It stands beside what was sold and goes into nothing that is left.
        $this->assertSame('6', self::plain(self::short($told['accounts']['rows'][0]['cells']['platform_roas'])));
    }

    #[Test]
    public function without_an_account_there_is_one_thing_to_do_and_no_empty_chart(): void
    {
        foreach (['overview', 'campaigns', 'budget', 'claims', 'creatives'] as $view) {
            $told = $this->page($view);
            $this->assertSame(['ways'], array_keys($told['blocks']), $view);
            $this->assertSame(['unavailable', 'enterprise_marketing.overview.nothing'], [$told['state'], $told['gaps'][0]['key']], $view);
        }
    }

    #[Test]
    public function who_may_not_see_sales_is_told_so_and_reads_the_rest(): void
    {
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-02', ['orders' => 1, 'value' => '40']);
        $this->sold($at['store'], '2026-05-01', '2026-05-02', 1, '40');
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], [$this->books['ours']->id]);

        foreach (['overview' => ['beside', 'left', 'pays'], 'claims' => ['beside', 'observed']] as $view => $not) {
            $told = $this->page($view, by: $reader);
            $this->assertEqualsCanonicalizing($not, array_column($told['withheld'], 'block'));
            $this->assertStringNotContainsString('store_sales', (string) json_encode($told['blocks']), $view);
            $this->assertNotContains('orders', array_column($told['coverage'], 'dataset'));
        }
    }

    /** X6.3 with other figures: a day at 100 is halved for three days and set back, and orders do not follow. */
    #[Test]
    public function a_budget_that_was_halved_and_set_back_is_compared_and_no_cause_is_named(): void
    {
        $at = $this->sources($this->ours);
        $this->campaign($at['ads'], 'c-1', 'Spring boxes', '2026-04-10', ['budget_day' => '100', 'learning' => 'done']);
        $this->campaign($at['ads'], 'c-1', 'Spring boxes', '2026-05-12', ['budget_day' => '50', 'learning' => 'done']);
        $this->campaign($at['ads'], 'c-1', 'Spring boxes', '2026-05-15', ['budget_day' => '100', 'learning' => 'learning']);
        $this->advertised($at['ads'], 'c-1', '2026-04-14', '2026-05-11', ['orders' => 10, 'value' => '400']);
        $this->advertised($at['ads'], 'c-1', '2026-05-12', '2026-05-14', ['spend' => '50', 'orders' => 4, 'value' => '160']);
        $this->advertised($at['ads'], 'c-1', '2026-05-15', '2026-05-31', ['orders' => 6, 'value' => '240']);
        $this->sold($at['store'], '2026-04-14', '2026-05-31', 1, '40');
        $told = $this->page('budget')['blocks'];

        $this->assertCount(1, $told['changed']['rows'], 'two changes within two weeks are one story');
        $cells = $told['changed']['rows'][0]['cells'];
        $this->assertSame('2 changes from 12 May 2026 to 15 May 2026: 100, 50, 100 KWD a day', $cells['what']['text']);
        $this->assertSame('enterprise_marketing.verdicts.went_together', $cells['verdict']['said']['key']);

        $asked = array_column($told['compared']['questions'], null, 'key');
        $this->assertSame(['100.000', '100.000'], [self::short($asked['ad_spend']['values']['before']), self::short($asked['ad_spend']['values']['after'])]);
        $this->assertSame(['10', '6'], [self::plain(self::short($asked['attributed_orders']['values']['before'])), self::plain(self::short($asked['attributed_orders']['values']['after']))]);
        $this->assertSame([null], array_values(array_unique(array_column($told['compared']['questions'], 'better'))), 'which of the spans was better is nobody\'s to say');

        $else = array_column(array_column($told['else']['sentences'], 'said'), 'key');
        $this->assertContains('enterprise_marketing.else.found.learning', $else);
        $this->assertContains('enterprise_marketing.else.found.season', $else, 'the feast fell into the days since');
        $this->assertContains('enterprise_marketing.else.no_cause', $else);
        $this->assertStringContainsString('nobody can say from it how long', $this->page('budget')['method']['text']);
    }

    #[Test]
    public function days_without_a_single_order_in_the_shop_are_named_beside_a_change(): void
    {
        $at = $this->sources($this->ours);
        $this->campaign($at['ads'], 'c-1', 'Spring boxes', '2026-04-10', ['budget_day' => '100']);
        $this->campaign($at['ads'], 'c-1', 'Spring boxes', '2026-05-06', ['budget_day' => '200']);
        $this->advertised($at['ads'], 'c-1', '2026-04-08', '2026-05-05', ['orders' => 10, 'value' => '400']);
        $this->advertised($at['ads'], 'c-1', '2026-05-06', '2026-05-31', ['spend' => '200', 'orders' => 5, 'value' => '200']);
        $this->sold($at['store'], '2026-04-08', '2026-05-08', 1, '40');
        $this->sold($at['store'], '2026-05-13', '2026-05-31', 1, '40');
        $said = array_column(array_column($this->page('budget')['blocks']['else']['sentences'], 'said'), 'text', 'key');

        $this->assertSame('The shops told of no order on 4 days since, the first on 9 May 2026.', $said['enterprise_marketing.else.found.outage']);
    }

    /** X6.2 and T15: one order that two platforms claim is one sale, on every page. */
    #[Test]
    public function an_order_two_platforms_claim_is_two_claims_and_one_sale(): void
    {
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-10', '2026-05-10', ['spend' => '20', 'claims' => [
            ['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'is_counted' => true, 'number' => '1', 'value' => '100'],
            ['key' => 'b', 'action' => 'purchase', 'window' => '28d_click', 'model' => 'last_click', 'is_counted' => false, 'number' => '1', 'value' => '100'],
        ]]);
        $this->advertised($at['adsTwo'], 's-1', '2026-05-10', '2026-05-10', ['spend' => '30', 'orders' => 1, 'value' => '100']);
        $this->sold($at['store'], '2026-05-10', '2026-05-10', 1, '100');
        $claims = $this->page('claims')['blocks'];
        $tiles = self::tiles($claims['beside']);

        $this->assertSame('100.000', $tiles['sold']);
        $this->assertSame('200.000', $tiles['claimed']);
        $this->assertCount(2, $claims['platforms']['rows']);
        $this->assertCount(3, $claims['windows']['rows'], 'a wider window is another way to count the same order');
        $this->assertContains('enterprise_marketing.claims.may_overlap', array_column(array_column($claims['warning']['sentences'], 'said'), 'key'));
        $this->assertContains('enterprise_marketing.claims.more_than_sold', array_column(array_column($claims['warning']['sentences'], 'said'), 'key'));

        $all = self::tiles($this->page('overview')['blocks']['beside']);
        $this->assertSame(['100.000', '1', '2'], [$all['store_sales'], $all['store_order_count'], self::plain($all['marketing_efficiency'])]);
        $this->assertSame(['100.000', '1'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours)]);
    }

    #[Test]
    public function a_creative_that_ran_two_days_is_not_compared(): void
    {
        $at = $this->sources($this->ours);

        foreach (['long' => ['a-1', 'video'], 'short' => ['a-2', 'image']] as $creative => [$ad, $format]) {
            $this->campaign($at['ads'], $ad, 'Advertisement '.$ad, '2026-04-20', ['level' => 'ad', 'campaign_key' => 'c-1', 'creative_key' => $creative]);
            $this->takeIn($at['ads'], 'creatives', [['key' => $creative, 'campaign_key' => 'c-1', 'ad_key' => $ad, 'format' => $format, 'headline' => 'Creative '.$creative]]);
        }

        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-20', ['ad_key' => 'a-1', 'orders' => 2, 'value' => '80']);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-02', ['ad_key' => 'a-2', 'orders' => 3, 'value' => '120']);
        $rows = array_column($this->page('creatives')['blocks']['creatives']['rows'], 'cells', 'key');

        $this->assertCount(2, $rows);
        $short = collect($rows)->first(static fn (array $one): bool => str_contains((string) json_encode($one['name']), 'short'));
        $long = collect($rows)->first(static fn (array $one): bool => str_contains((string) json_encode($one['name']), 'long'));
        $this->assertStringContainsString('too_little', (string) json_encode($short['says']));
        $this->assertStringStartsWith('none', (string) self::short($short['ad_cost_per_claimed_order']), 'six claimed orders carry no cost of one');
        $this->assertStringContainsString('enough', (string) json_encode($long['says']));
        $this->assertSame('50.000', self::short($long['ad_cost_per_claimed_order']));
    }

    private static function plain(?string $one): ?string
    {
        return $one === null || ! str_contains($one, '.') || preg_match('/\.\d{3}$/', $one) === 1 && ! str_starts_with($one, '0') && strlen($one) > 7 ? $one : rtrim(rtrim($one, '0'), '.');
    }
}
