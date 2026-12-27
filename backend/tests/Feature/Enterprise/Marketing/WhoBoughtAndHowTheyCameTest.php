<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Marketing;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AdvertisingOfTheWorld;
use Tests\TestCase;

/** The way from an advertisement to an order, who bought, and what a season did. */
final class WhoBoughtAndHowTheyCameTest extends TestCase
{
    use AdvertisingOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-02 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_CUSTOMERS]);
        $this->everythingIsReadSince('2026-02-10');
    }

    #[Test]
    public function a_share_of_the_way_is_only_told_within_one_who_measured_it(): void
    {
        $at = $this->sources($this->ours);
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-02', ['shown' => 10000, 'clicks' => 200]);
        $site = fn (string $key): ConnectSource => $this->giveSource($this->accountOf($this->ours, 'invented_counting'.$key), $this->ours, 'web_property', 'site-'.$key);
        [$one, $other] = [$site('a'), $site('b')];
        $this->takeIn($one, 'web_days', [
            ['key' => '1', 'on_day' => '2026-05-01', 'channel' => 'Paid Social', 'visits' => 100, 'people' => 80, 'product_views' => 250, 'carts' => 40, 'checkouts' => 20, 'purchases' => 5, 'is_sampled' => true],
            ['key' => '2', 'on_day' => '2026-05-01', 'channel' => 'Direct', 'visits' => 60, 'people' => 50, 'product_views' => 70, 'carts' => 8, 'checkouts' => 4, 'purchases' => 3, 'is_sampled' => false],
        ]);
        $this->takeIn($other, 'web_days', [['key' => '1', 'on_day' => '2026-05-01', 'channel' => 'Direct', 'visits' => 30, 'purchases' => 1, 'is_sampled' => false]]);
        $this->sold($at['store'], '2026-05-01', '2026-05-02', 5, '10');
        $told = $this->page('funnel')['blocks'];

        $this->assertSame(['shown' => null, 'clicked' => '2'], array_map(self::plain(...), array_column($told['ads']['stages'], 'of_before', 'key')));
        $this->assertSame(['visits' => '160', 'product_views' => '320', 'carts' => '48', 'checkouts' => '24', 'purchases' => '8'], array_map(self::short(...), array_column($told['site']['stages'], 'value', 'key')), 'the other property is not added');
        $this->assertSame([null, null, '15', '50', '33.333'], array_map(self::plain(...), array_column($told['site']['stages'], 'of_before')), 'more articles than visits is no share');
        $said = array_column(array_column($told['says']['sentences'], 'said'), 'key');
        $this->assertContains('enterprise_marketing.funnel.sampled', $said);
        $this->assertContains('enterprise_marketing.funnel.several', $said);
        $this->assertContains('enterprise_marketing.funnel.differs', $said);
        $this->assertSame('10', self::tiles($told['orders'])['store_order_count']);
        $this->assertSame(['100', '60'], array_map(static fn (array $row): ?string => self::short($row['cells']['visits']), $told['channels']['rows']));

        $chosen = $this->page('funnel', ['source' => $other->id])['blocks'];
        $this->assertSame('30', self::short($chosen['site']['stages'][0]['value']));
        $this->assertStringStartsWith('none', (string) self::short($chosen['site']['stages'][2]['value']), 'what a site does not measure is not nought');
    }

    /** 25 began in March with 100 each, five of them ordered 50 again in April; 20 began in April with 40. */
    #[Test]
    public function customers_are_followed_from_the_month_they_began(): void
    {
        $at = $this->sources($this->ours);
        $this->bought($at['store'], 'march', 25, '2026-03-10', '100');
        $this->bought($at['store'], 'march', 5, '2026-04-10', '50', isFirst: false);
        $this->bought($at['store'], 'april', 20, '2026-04-15', '40');
        $this->bought($at['store'], 'before', 30, '2026-02-15', '10');
        $this->bought($at['store'], 'few', 3, '2026-05-20', '10');
        $this->bought($at['store'], 'before', 20, '2026-05-05', '10', isFirst: false);
        $this->advertised($at['ads'], 'c-1', '2026-04-01', '2026-04-01', ['spend' => '400']);
        $told = $this->page('customers', ['start' => '2026-04-01', 'end' => '2026-05-31'], $this->owner);
        $rows = array_column($told['blocks']['worth']['rows'], null, 'began');

        $this->assertSame(['2026-03-01', '2026-04-01'], array_keys($rows), 'February was read from its tenth day, so nobody can be said to have begun in it, and three people are not told');
        $this->assertSame([25, 20], array_column($rows, 'number'));
        // 2,500 of 25, then 250 more: 100 and 110. April: 800 of 20, and nothing in May.
        $this->assertSame(['100.000', '110.000', '110.000'], array_map(self::short(...), array_filter($rows['2026-03-01']['values'])));
        $this->assertSame(['40.000', '40.000'], array_map(self::short(...), array_filter($rows['2026-04-01']['values'])), 'a month that has not come yet is no nought');
        $this->assertSame(['20', '0'], array_map(self::plain(...), array_column($told['blocks']['came_back']['bars'], 'value')));
        $this->assertContains('enterprise_marketing.customers.few', array_column($told['gaps'], 'key'));

        $who = self::tiles($told['blocks']['who']);
        $this->assertSame(['23', '25'], [$who['new'], $who['again']]);
        $this->assertSame('17.391', $who['cost'], '400 for 23 new customers, whoever brought them');
        $this->assertStringNotContainsString($this->mark('march', 1), (string) json_encode($told), 'no mark of a person leaves the engine');
    }

    #[Test]
    public function orders_in_another_currency_are_worth_what_their_day_says_and_nothing_without_a_rate(): void
    {
        $at = $this->sources($this->ours);
        // One dinar is 3.25 dollars. What a rial comes to nobody said.
        $this->mirror('ours')->rate('USD', '2026-03-01', '3.25');

        foreach (['store' => 'USD', 'storeTwo' => 'SAR'] as $shop => $currency) {
            DB::table('connect_sources')->where('id', $at[$shop]->id)->update(['currency' => $currency]);
            $at[$shop]->refresh();
        }

        $this->bought($at['store'], 'before', 1, '2026-02-15', '10');
        $this->bought($at['store'], 'march', 25, '2026-03-10', '130');
        $told = fn (): array => $this->page('customers', ['start' => '2026-04-01', 'end' => '2026-05-31'], $this->owner);
        $this->assertSame(['enterprise_marketing.customers.nobody'], array_column($told()['gaps'], 'key'), 'nothing ordered is another thing than orders without a name');

        $this->bought($at['storeTwo'], 'april', 20, '2026-04-10', '40');
        $rows = $told()['blocks']['worth']['rows'];
        $this->assertSame(['40.000', 'none: missing_exchange_rate'], [self::short($rows[0]['values'][0]), self::short($rows[1]['values'][0])]);
    }

    #[Test]
    public function a_group_of_a_few_people_is_not_told(): void
    {
        $at = $this->sources($this->ours);
        $this->bought($at['store'], 'may', 5, '2026-05-10', '100');
        $told = $this->page('customers');

        $this->assertStringStartsWith('none', (string) self::tiles($told['blocks']['who'])['new']);
        $this->assertArrayNotHasKey('worth', array_filter($told['blocks'], static fn (array $one): bool => ($one['rows'] ?? []) !== []));
        $this->assertArrayNotHasKey('countries', $told['blocks']);
    }

    /** 24 people of April come back in May, and one is new. */
    #[Test]
    public function a_part_of_a_few_people_is_not_told_and_cannot_be_worked_out(): void
    {
        $at = $this->sources($this->ours);
        $this->bought($at['store'], 'april', 24, '2026-04-10', '10');
        $this->bought($at['store'], 'april', 24, '2026-05-10', '10', isFirst: false);
        $this->bought($at['store'], 'solo', 1, '2026-05-12', '10');
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31');
        $who = $this->page('customers', by: $this->owner)['blocks']['who'];

        $this->assertSame(['new', 'again', 'cost'], array_keys(array_filter(self::tiles($who), static fn (?string $one): bool => str_starts_with((string) $one, 'none'))));
        $this->assertStringContainsString('could be worked out', (string) json_encode($who));
        $this->assertStringStartsWith('none', (string) self::tiles($this->page('overview')['blocks']['beside'])['ad_cost_per_new_customer'], 'what was spent beside it would tell how many they were');
    }

    /** 40 in one country, 25 in another and one person in a third: the one stands with the 25. */
    #[Test]
    public function a_small_country_never_stands_alone_nor_is_what_is_left_of_the_whole(): void
    {
        $at = $this->sources($this->ours);

        foreach (['KW' => 40, 'SA' => 25, 'BH' => 1] as $country => $number) {
            $this->bought($at['store'], $country, $number, '2026-05-10', '10', country: $country);
        }

        $rows = array_column($this->page('customers')['blocks']['countries']['rows'], 'cells', 'key');
        $this->assertSame(['country-KW', 'others'], array_keys($rows));
        $this->assertSame(['40', null, '26'], [self::short($rows['country-KW']['store_customers']), $rows['others']['store_customers'], self::short($rows['others']['store_order_count'])]);
    }

    /** Ten who bought in one shop in April buy in the other one in May, which has never seen them. One person is new to the company, and twenty more. */
    #[Test]
    public function who_bought_in_another_shop_of_the_company_before_is_no_new_customer(): void
    {
        $at = $this->sources($this->ours);
        $this->bought($at['store'], 'april', 24, '2026-04-10', '10');
        $this->bought($at['storeTwo'], 'april', 24, '2026-05-15', '10');
        $this->bought($at['store'], 'may', 21, '2026-05-12', '10');
        // New on the twelfth, and new to the second shop two weeks later: one new customer and not two.
        $this->bought($at['storeTwo'], 'may', 21, '2026-05-26', '10');
        $this->advertised($at['ads'], 'c-1', '2026-05-01', '2026-05-31', ['spend' => '21']);
        $who = self::tiles($this->page('customers', by: $this->owner)['blocks']['who']);

        $this->assertSame(['21', '24', '31.000'], [$who['new'], $who['again'], $who['cost']], '31 days of 21 for 21 people');
        $this->assertSame('21', $this->said('store_new_customers', $this->ours));
        $theirs = $this->sources($this->theirs);
        $this->bought($theirs['store'], 'april', 24, '2026-05-15', '10');
        $this->assertSame('24', self::tiles($this->page('customers', ['companies' => (string) $this->theirs->id], $this->owner)['blocks']['who'])['new'], 'a company knows nothing of the customers of another');
    }

    /** One shop sells five a day all along. The other does too, and is read since six days before the feast. */
    #[Test]
    public function a_season_is_held_against_the_weeks_before_over_the_same_shops(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-20 09:00', 'Asia/Kuwait'));
        $at = $this->sources($this->ours);
        $this->sold($at['store'], '2026-04-01', '2026-06-19', 5, '40', ['country' => 'KW']);
        $this->sold($at['storeTwo'], '2026-05-20', '2026-06-19', 5, '40', ['country' => 'KW', 'number_ends' => 'x']);
        $this->readAs([$at['store']->id => ['2026-04-01', '2026-06-20'], $at['storeTwo']->id => ['2026-05-20', '2026-06-20']]);
        $told = $this->page('seasons', ['start' => '2026-05-01', 'end' => '2026-06-19'])['blocks'];
        $adha = collect($told['past']['rows'])->firstWhere('key', 'adha-2026-05-26')['cells'];

        $this->assertSame(['10', '0', 'estimated'], [self::plain($adha['orders']), self::plain($adha['against']), $adha['against']['state']]);
        $this->assertStringContainsString($at['storeTwo']->name, $adha['against']['basis']);
        $this->assertSame(['5'], array_values(array_unique(array_map(static fn (array $row): ?string => self::plain($row['cells']['orders']), $told['weekdays']['rows']))));
    }

    #[Test]
    public function a_season_is_told_for_the_places_that_are_sold_to_and_beside_the_weeks_before(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $at = $this->sources($this->ours);
        $this->sold($at['store'], '2026-01-01', '2026-02-17', 1, '10', ['country' => 'KW']);
        $this->sold($at['store'], '2026-02-18', '2026-03-19', 3, '10', ['country' => 'KW']);
        $this->sold($at['store'], '2026-03-20', '2026-06-01', 1, '10', ['country' => 'KW']);
        $told = $this->page('seasons');
        $past = array_column(array_column($told['blocks']['past']['rows'], 'cells'), null, null);
        $ramadan = collect($told['blocks']['past']['rows'])->firstWhere('key', 'ramadan-2026-02-18')['cells'];

        $this->assertNotEmpty($past);
        $this->assertSame(['3', '200'], [self::plain($ramadan['orders']), self::plain($ramadan['against'])]);
        $names = array_column(array_column($told['blocks']['coming']['rows'], 'cells'), 'name');
        $this->assertNotContains('enterprise_marketing.seasons.national_sa', array_column($names, 'key'), 'nothing is sold there');
        $this->assertContains('enterprise_marketing.seasons.few_years', array_column($told['gaps'], 'key'));
        $this->assertCount(7, $told['blocks']['weekdays']['rows']);
        $this->assertSame('1', self::plain($told['blocks']['weekdays']['rows'][4]['cells']['orders']));
    }

    private function bought(ConnectSource $shop, string $who, int $number, string $day, string $total, bool $isFirst = true, string $country = 'KW'): void
    {
        $this->takeIn($shop, 'orders', array_map(fn (int $one): array => [
            'key' => "{$who}-{$day}-{$one}", 'number' => "{$who}-{$day}-{$one}", 'seen_at' => $day.'T10:00:00Z', 'placed_at' => $day.'T10:00:00Z', 'state' => 'completed', 'currency' => $shop->currency, 'goods' => $total, 'total' => $total, 'tax' => '0', 'is_tax_inside' => false,
            'customer' => $this->mark($who, $one), 'is_first_order' => $isFirst, 'country' => $country,
        ], range(1, $number)));
    }

    private function mark(string $who, int $one): string
    {
        return $this->unattended($this->ours, fn (): string => app(Persons::class)->digest((int) $this->ours->id, 'customer', "{$who}-{$one}@example.test"));
    }
}
