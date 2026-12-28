<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Marketing;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Marketing\Watch\Questions;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\Jurisdiction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** What was not looked at, not read, not permitted or not worth anything here is said as that: on the pages of advertising and to a guardian. */
final class WhatIsNotKnownIsSaidTest extends TestCase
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

    /** Nine move 5 a day three times over, one moves 45,000 once. Eight are looked at. */
    #[Test]
    public function the_budget_that_moved_most_money_is_looked_at_first_and_the_rest_are_counted(): void
    {
        $at = $this->sources($this->ours);

        foreach (range(1, 9) as $n) {
            foreach (['2026-04-05' => '10', '2026-05-06' => '5', '2026-05-08' => '10'] as $day => $budget) {
                $this->campaign($at['ads'], 'c-'.$n, 'Small '.$n, $day, ['budget_day' => $budget]);
            }

            $this->advertised($at['ads'], 'c-'.$n, '2026-04-05', '2026-05-31', ['spend' => '10', 'orders' => 1, 'value' => '5']);
        }

        $small = $this->page('overview')['blocks']['look'];
        $this->assertSame(['enterprise_marketing.look.not_looked'], self::keys($small), 'that one was left out is not that nothing stands out');
        $this->assertInstanceOf(Unavailable::class, $this->watch('ad_budget_was_moved'));

        $this->campaign($at['ads'], 'z-large', 'The large one', '2026-04-05', ['budget_day' => '50000']);
        $this->campaign($at['ads'], 'z-large', 'The large one', '2026-05-06', ['budget_day' => '5000']);
        $this->advertised($at['ads'], 'z-large', '2026-04-05', '2026-05-05', ['spend' => '50000', 'orders' => 1000, 'value' => '200000']);
        $this->advertised($at['ads'], 'z-large', '2026-05-06', '2026-05-31', ['spend' => '5000', 'orders' => 100, 'value' => '20000']);

        $told = $this->page('budget');
        $this->assertSame('The large one', $told['blocks']['changed']['rows'][0]['cells']['name']);
        $this->assertContains('enterprise_marketing.look.not_looked', array_column($told['gaps'], 'key'));
        $look = $this->page('overview')['blocks']['look'];
        $this->assertStringContainsString('The large one', $look['sentences'][0]['said']['text']);
        $this->assertStringContainsString('were not looked at here: 2.', $look['sentences'][1]['said']['text']);
        [$one] = $this->watch('ad_budget_was_moved');
        $this->assertSame(['-90.0', Insight::URGENT], [$one->figures['percent'], $one->severity]);
        $this->assertStringContainsString('were not looked at here: 2.', $one->limitations[0]['en']);
    }

    /** One company plans 3,100 and has spent 2,000 of it; the other spent 3,100 and has no plan. */
    #[Test]
    public function a_plan_is_held_against_what_its_own_companies_spent(): void
    {
        $this->plan('3100');
        $this->advertised($this->sources($this->ours)['ads'], 'c-1', '2026-05-01', '2026-05-20');
        $this->advertised($this->sources($this->ownBooks)['ads'], 'c-1', '2026-05-01', '2026-05-31');
        $both = ['companies' => $this->ours->id.','.$this->ownBooks->id];
        $told = $this->page('budget', $both, $this->owner);
        $tiles = self::tiles($told['blocks']['pace']);

        $this->assertSame(['2000.000', '3100.000', '1100.000'], [$tiles['spent'], $tiles['planned'], $tiles['left']]);
        $gap = collect($told['gaps'])->firstWhere('key', 'enterprise_marketing.budget.without');
        $this->assertStringContainsString($this->ownBooks->displayName('en'), $gap['text']);
        $this->assertStringContainsString($this->ownBooks->displayName('ar'), $gap['text_ar']);
        $this->assertStringContainsString($this->ownBooks->displayName('en'), $this->page('overview', $both, $this->owner)['blocks']['look']['sentences'][0]['said']['text']);
    }

    #[Test]
    public function a_plan_without_a_rate_is_a_plan(): void
    {
        $at = $this->sources($this->ours);
        DB::table('connect_sources')->where('id', $at['ads']->id)->update(['currency' => 'USD']);
        $this->plan('1000');
        $this->advertised($at['ads']->refresh(), 'c-1', '2026-05-01', '2026-05-31');
        $told = $this->page('budget', ['currency' => 'USD'], $this->owner);

        $this->assertSame('none: missing_exchange_rate', self::tiles($told['blocks']['pace'])['planned']);
        $this->assertSame('enterprise_marketing.budget.states.no_rate', self::keys($told['blocks']['says'])[0]);
        $this->assertNotContains('enterprise_marketing.budget.no_plan', array_column($told['gaps'], 'key'));
    }

    /** 6,200 are planned. One account is read to the end of May, the other to the fifth: that 3,600 are little cannot be said, that 6,600 are too much can. */
    #[Test]
    public function an_account_that_is_down_is_no_month_that_spent_too_little(): void
    {
        $this->plan('6200');
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31');
        $this->advertised($at['adsTwo'], 'c-2', '2026-05-01', '2026-05-05');
        $this->readAs([$at['adsTwo']->id => ['2026-01-01', '2026-05-05']]);
        $said = $this->page('budget', by: $this->owner)['blocks']['says']['sentences'][0];

        $this->assertSame(['enterprise_marketing.budget.states.unknown', 'unknown'], [$said['said']['key'], $said['tone']]);
        $this->assertStringContainsString($at['adsTwo']->name, $said['said']['text']);
        $this->assertContains('enterprise_marketing.budget.states.unknown', self::keys($this->page('overview', by: $this->owner)['blocks']['look']));
        $found = $this->watch('ad_spend_leaves_its_plan', $this->owner);
        $this->assertInstanceOf(Unavailable::class, $found);
        $this->assertStringContainsString($at['adsTwo']->name, $found->said['en']);

        $this->advertised($at['ads'], 'c-3', '2026-05-01', '2026-05-30');
        [$one] = $this->watch('ad_spend_leaves_its_plan', $this->owner);
        $this->assertSame(Insight::URGENT, $one->severity);
        $this->assertStringContainsString($at['adsTwo']->name, $one->limitations[0]['en'], 'what was not told is said of it');
    }

    /** The shop had reductions and four silent days, and an article ran out. Who may not read orders learns neither, and learns that it was not looked at. */
    #[Test]
    public function what_rests_on_orders_stock_or_plans_is_told_to_who_may_read_these(): void
    {
        $at = $this->sources($this->ours);
        $this->plan('6200');
        $this->campaign($at['ads'], 'c-1', 'Spring', '2026-04-05', ['budget_day' => '100']);
        $this->campaign($at['ads'], 'c-1', 'Spring', '2026-05-06', ['budget_day' => '200']);
        $this->advertised($at['ads'], 'c-1', '2026-04-08', '2026-05-05', ['orders' => 10, 'value' => '400']);
        $this->advertised($at['ads'], 'c-1', '2026-05-06', '2026-05-31', ['spend' => '200', 'orders' => 5, 'value' => '200']);
        $this->sold($at['store'], '2026-04-01', '2026-05-08', 2, '40', ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'BOX', 'quantity' => 1, 'unit_price' => '40', 'total' => '40']]]]);
        $this->sold($at['store'], '2026-05-13', '2026-05-31', 2, '40', ['reduction' => '5', 'coupon' => 'X']);
        $this->takeIn($at['store'], 'stock', [['key' => 'BOX/2026-05-20', 'on_day' => '2026-05-20', 'place_key' => 'here', 'sku' => 'BOX', 'on_hand' => '0', 'free' => '0']]);
        $reader = fn (string ...$more): User => $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING, ...$more], [$this->books['ours']->id]);
        $of = fn (User $by): array => array_map(static fn (string $one): string => substr($one, strlen('enterprise_marketing.else.')), self::keys($this->page('budget', by: $by)['blocks']['else']));
        [$orders, $stock] = [['found.promotion', 'found.outage'], ['found.stock']];

        $told = $this->page('budget', by: $few = $reader());
        $this->assertSame([], array_intersect([...$orders, ...$stock], $of($few)));
        $this->assertSame([], array_diff(['unseen.orders_kept', 'unseen.stock_kept'], $of($few)));
        $this->assertSame(['5700.000', 'none: not_permitted'], [self::tiles($told['blocks']['pace'])['spent'], self::tiles($told['blocks']['pace'])['planned']]);
        $this->assertStringNotContainsString('6200.000', (string) json_encode([$told, $this->page('overview', by: $few)]));

        $sells = $of($reader(P::ENTERPRISE_VIEW_COMMERCE));
        $this->assertSame([], array_diff([...$orders, 'unseen.stock_kept'], $sells));
        $this->assertSame([], array_intersect($stock, $sells));
        $this->assertSame([], array_diff([...$orders, ...$stock], $of($reader(P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_SUPPLY))));
    }

    /** 3,100 dinars are claimed by one account and 155 orders in dollars by the other. */
    #[Test]
    public function an_account_whose_claims_have_no_rate_leaves_the_whole_open(): void
    {
        $at = $this->sources($this->ours);
        DB::table('connect_sources')->where('id', $at['adsTwo']->id)->update(['currency' => 'USD']);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31', ['orders' => 2, 'value' => '100']);
        $this->advertised($at['adsTwo']->refresh(), 'c-2', '2026-05-01', '2026-05-31', ['orders' => 5, 'value' => '700']);
        $this->sold($at['store'], '2026-05-01', '2026-05-31', 9, '100');
        $tiles = array_column($this->page('claims')['blocks']['beside']['tiles'], 'value', 'key');

        $this->assertSame(['3100.000', 'estimated'], [$tiles['claimed']['value'], $tiles['claimed']['state']]);
        $this->assertStringContainsString('At least this much: '.$at['adsTwo']->name, $tiles['claimed']['basis']);
        $this->assertSame(array_fill_keys(['really', 'overlap', 'unclaimed'], 'none: missing_exchange_rate'), array_map(self::short(...), array_intersect_key($tiles, ['really' => 1, 'overlap' => 1, 'unclaimed' => 1])));
    }

    /** Four are claimed on each of 31 days, and the shop is read for the last twelve of them, with five a day. */
    #[Test]
    public function claims_are_held_against_the_shops_over_the_days_both_are_known(): void
    {
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31', ['orders' => 4, 'value' => '40']);
        $this->sold($at['store'], '2026-05-20', '2026-05-31', 5, '40');
        $this->readAs([$at['store']->id => ['2026-05-20', '2026-06-02']]);

        $this->assertSame([], $this->watch('ad_claims_beyond_sales'), '48 of 60');
        $this->assertArrayNotHasKey('warning', $this->page('claims')['blocks']);
        $this->assertInstanceOf(Unavailable::class, $this->watch('ad_new_customers_cost_more'));

        $this->advertised($at['adsTwo'], 'c-2', '2026-05-01', '2026-05-31', ['orders' => 4, 'value' => '40']);
        [$one] = $this->watch('ad_claims_beyond_sales');
        $this->assertSame(['96', '60'], [$one->figures['claimed'], $one->figures['orders']]);
        $this->assertStringContainsString('20 May 2026', $one->limitations[0]['en']);
        $this->assertContains('enterprise_marketing.claims.more_than_sold_within', self::keys($this->page('claims')['blocks']['warning']));
    }

    /** The orders name a platform that is connected and a campaign it has. A third way names somebody nobody connected. */
    #[Test]
    public function an_account_whose_campaigns_wait_for_their_orders_is_not_called_unconnected(): void
    {
        $at = $this->sources($this->ours);
        $this->campaign($at['ads'], 'c-1', 'Spring', '2026-04-05');
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31', ['orders' => 1, 'value' => '40']);
        $line = ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'B', 'quantity' => 1, 'unit_price' => '40', 'total' => '40', 'cost' => '10']]]];
        $this->sold($at['store'], '2026-05-01', '2026-05-31', 1, '40', ['came_source' => 'somewhere', 'came_medium' => 'cpc', 'came_campaign' => 'spring'] + $line);
        $told = $this->page('overview', by: $this->owner);
        $tiles = static fn (array $told): array => [array_column($told['blocks']['beside']['tiles'], 'value', 'key')['marketing_efficiency'], array_column($told['blocks']['pays']['tiles'], 'value', 'key')['there_is'], $told['blocks']['left']['to']['value']];

        $this->assertSame(['enterprise_marketing.elsewhere.waiting'], array_column($told['gaps'], 'key'));
        $this->assertStringNotContainsString('At most this much', (string) json_encode($tiles($told)));

        $this->sold($at['store'], '2026-05-01', '2026-05-31', 1, '40', ['came_source' => 'nobody_knows', 'came_medium' => 'cpc', 'number_ends' => 'x'] + $line);
        $told = $this->page('overview', by: $this->owner);
        $this->assertSame(['enterprise_marketing.elsewhere.gap', 'enterprise_marketing.elsewhere.waiting'], array_column($told['gaps'], 'key'));

        foreach ($tiles($told) as $one) {
            $this->assertStringContainsString('At most this much: money spent at nobody_knows', $one['basis']);
        }
    }

    #[Test]
    public function what_is_asked_of_one_account_is_told_of_that_one(): void
    {
        $this->plan('1000');
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31', ['orders' => 2, 'value' => '100']);
        $this->advertised($at['adsTwo'], 'c-2', '2026-04-08', '2026-05-31', ['orders' => 2, 'value' => '100', 'shown' => 90000]);
        $this->campaign($at['adsTwo'], 'c-2', 'Of the other', '2026-04-05', ['budget_day' => '10']);
        $this->campaign($at['adsTwo'], 'c-2', 'Of the other', '2026-05-06', ['budget_day' => '100']);
        $this->sold($at['store'], '2026-05-01', '2026-05-31', 2, '100');
        $one = ['source' => $at['ads']->id];

        $this->assertSame(['310000', '6200'], array_map(static fn (array $step): ?string => self::short($step['value']), $this->page('funnel', $one)['blocks']['ads']['stages']));
        $this->assertSame(['sold' => '6200.000', 'claimed' => '3100.000', 'really' => '3100.000'], self::tiles($this->page('claims', $one)['blocks']['beside']), 'what another claims is not known here');
        $this->assertCount(5, $this->page('claims')['blocks']['beside']['tiles']);
        $overview = $this->page('overview', $one, $this->owner)['blocks'];
        $this->assertSame(['enterprise_marketing.look.nothing'], self::keys($overview['look']), 'the plan is of all accounts');
        $this->assertStringNotContainsString('Of the other', (string) json_encode($overview['course']));
        $this->assertStringContainsString('Of the other', (string) json_encode($this->page('overview')['blocks']['course']));
        $this->assertArrayNotHasKey('changed', $this->page('campaigns', $one)['blocks']);

        $site = $this->giveSource($this->accountOf($this->ours, 'invented_counting'), $this->ours, 'web_property', 'site-a');
        $this->takeIn($site, 'web_days', [['key' => '1', 'on_day' => '2026-05-01', 'channel' => 'Direct', 'visits' => 30, 'is_sampled' => false]]);
        $this->assertSame('3100000', self::short($this->page('funnel', ['source' => $site->id])['blocks']['ads']['stages'][0]['value']), 'a property that counts visits has no advertisements to choose from');
    }

    private function plan(string $amount): void
    {
        DB::table('budgets')->insert(['company_id' => $this->books['ours']->id, 'measure' => 'ad_spend', 'scope' => 'company', 'member_key' => '', 'period_type' => 'month', 'period_start' => '2026-05-01', 'period_end' => '2026-05-31', 'amount' => $amount, 'currency_code' => 'KWD', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param  array<string, mixed>  $block  of sentences  @return list<string> */
    private static function keys(array $block): array
    {
        return array_column(array_column($block['sentences'], 'said'), 'key');
    }

    private function watch(string $key, ?User $by = null): mixed
    {
        $by ??= $this->insider;
        $this->actingAs($by);

        return app(LegalEntityContext::class)->runOverThese($by, [(int) $this->ours->id], fn (): mixed => Questions::detector($key)->detect(MetricContext::from(app(CompanyContext::class), DateRange::of('2026-05-01', '2026-05-31', 'custom'), 'KWD'), $by));
    }

    /** One store was counted on the eighth and holds 40, the other on the twentieth and holds none: the article was never gone. */
    #[Test]
    public function an_article_that_lies_in_one_store_was_not_gone_because_another_was_counted_empty(): void
    {
        $at = $this->sources($this->ours);
        $this->campaign($at['ads'], 'c-1', 'Spring', '2026-04-05', ['budget_day' => '100']);
        $this->campaign($at['ads'], 'c-1', 'Spring', '2026-05-06', ['budget_day' => '200']);
        $this->advertised($at['ads'], 'c-1', '2026-04-08', '2026-05-05', ['orders' => 10, 'value' => '400']);
        $this->advertised($at['ads'], 'c-1', '2026-05-06', '2026-05-31', ['spend' => '200', 'orders' => 5, 'value' => '200']);
        $this->sold($at['store'], '2026-04-01', '2026-05-31', 2, '40', ['children' => ['order_lines' => [['key' => 'a', 'sku' => 'BOX', 'quantity' => 1, 'unit_price' => '40', 'total' => '40']]]]);
        $count = fn (string $in, string $day, string $free) => $this->takeIn($at[$in], 'stock', [['key' => 'BOX/'.$day, 'on_day' => $day, 'place_key' => 'here', 'sku' => 'BOX', 'on_hand' => $free, 'free' => $free]]);
        $said = fn (): array => array_intersect(['enterprise_marketing.else.found.stock'], self::keys($this->page('budget', by: $this->owner)['blocks']['else']));

        $count('store', '2026-05-08', '40');
        $count('storeTwo', '2026-05-20', '0');
        $this->assertSame([], $said());

        $count('store', '2026-05-20', '0');
        $this->readAgain();
        $this->assertCount(1, $said());
    }

    /** The account counts its days in Los Angeles, the company in Kuwait. Another name for the hours of Kuwait is no other day. */
    #[Test]
    public function an_account_whose_days_begin_at_another_hour_is_named_where_its_days_meet_those_of_the_company(): void
    {
        $at = $this->sources($this->ours);
        $place = Jurisdiction::query()->create(['code' => 'ZZ', 'country_code' => 'ZZ', 'level' => 'country', 'name' => 'Invented place']);
        $place->forceFill(['timezone' => 'Asia/Kuwait'])->save();
        $this->ours->forceFill(['jurisdiction_id' => $place->id])->save();
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31', ['orders' => 2, 'value' => '100']);
        $this->sold($at['store'], '2026-05-01', '2026-05-31', 9, '100');
        $told = fn (string $page, mixed $by = null): string => json_encode($this->page($page, by: $by)['gaps']);
        DB::table('connect_sources')->where('id', $at['ads']->id)->update(['zone' => 'Asia/Riyadh']);
        $this->assertStringNotContainsString('begin at another hour', $told('overview').$told('claims'));

        DB::table('connect_sources')->where('id', $at['ads']->id)->update(['zone' => 'America/Los_Angeles']);
        $this->readAgain();
        $this->assertStringContainsString("The days of {$at['ads']->name} begin at another hour", $told('overview'));
        $this->assertStringContainsString("The days of {$at['ads']->name} begin at another hour", $told('claims'));
        $few = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], [$this->books['ours']->id]);
        $this->assertStringNotContainsString('begin at another hour', $told('overview', $few), 'who reads no orders holds nothing against them');
    }

    /** As after some minutes: nothing that was told before is told from memory. */
    private function readAgain(): void
    {
        $this->app->forgetScopedInstances();
        Cache::flush();
    }
}
