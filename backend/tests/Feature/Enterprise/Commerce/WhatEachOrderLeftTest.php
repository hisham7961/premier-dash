<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Commerce;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** What is left of an order after its own costs, and what is said where one of them is not known. */
final class WhatEachOrderLeftTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use SellsAndCosts;
    use ThingsOfTheWorld {
        ThingsOfTheWorld::look as findThings;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShops();
        $this->everythingIsReadSince('2026-01-01');
    }

    /** §7.1: 120 sold, 40 for the goods, 15 % commission, 12 for sending it, 15 for advertising it. 35 are left, 29.166… of a hundred. */
    #[Test]
    public function the_example_of_the_specification_comes_out_to_the_last_place(): void
    {
        $market = $this->giveSource($this->accountOf($this->ours, 'invented_market'), $this->ours, 'marketplace', 'market-1');
        $this->sold('m-1', '120', ['currency' => 'SAR', 'came_campaign' => 'Spring'], [['cost' => '40', 'total' => '120']], $market);
        $this->takeIn($market, 'payouts', [['key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-20', 'amount' => '90', 'currency' => 'SAR', 'children' => ['payout_items' => [
            ['key' => 'a', 'kind' => 'charge', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '120', 'currency' => 'SAR'], ['key' => 'b', 'kind' => 'commission', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '-18', 'currency' => 'SAR'],
            ['key' => 'c', 'kind' => 'fulfilment', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '-12', 'currency' => 'SAR'],
        ]]]]);
        $this->takeIn($this->of['ads'], 'campaigns', [['key' => 'c1', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on']]);
        $this->takeIn($this->of['ads'], 'ad_days', [['key' => 'd1', 'on_day' => '2026-05-10', 'campaign_key' => 'c1', 'spend' => '15', 'currency' => 'SAR']]);
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $this->findThings($this->ours, 'order');

        $told = $this->opens('commerce.order_360', ['order' => $this->thingOf($this->ours, 'order', $market, 'm-1')]);
        $steps = $this->block($told, 'from_sale_to_left');

        $this->assertSame('120.00', self::short($steps['from']['value']));
        $this->assertSame(['goods' => '-40.00', 'marketplace_fee' => '-18.00', 'delivery' => '-12.00', 'advertising' => '~-15.00'], array_map(self::short(...), array_column($steps['steps'], 'value', 'key')));
        $this->assertSame('~35.00', self::short($steps['to']['value']));
        $this->assertSame('~29.17', $this->rows($this->opens('commerce.orders', ['currency' => 'SAR']), 'orders')['order-'.$this->idOf('m-1')]['share']);
    }

    #[Test]
    public function an_order_whose_goods_have_no_cost_is_in_no_sum_of_what_is_left_and_makes_no_margin_of_a_hundred(): void
    {
        $this->sold('1', '100', lines: [['cost' => '60', 'total' => '100']]);
        $this->sold('2', '300', lines: [['cost' => '50', 'total' => '150'], ['total' => '150']]);
        $this->feeOf('ch-1', '1', '100', '3');
        $this->feeOf('ch-2', '2', '300', '9');

        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $told = $this->opens('commerce.orders');

        $this->assertSame(['left' => '~37.000', 'left_share' => '~37.00', 'store_sales_kept' => '400.000', 'store_order_count' => '2', 'store_given_back_of_orders' => '0.000', 'cost_known' => '25.00'], $this->tiles($told));
        $rows = $this->rows($told, 'orders');
        $this->assertSame(['~37.000', 'none: no_cost_basis'], [$rows['order-'.$this->idOf('1')]['left'], $rows['order-'.$this->idOf('2')]['left']]);
        $this->assertSame('Cost of the goods, Delivery, Advertising', $rows['order-'.$this->idOf('2')]['unknown']);
        $this->assertSame('1 of 2 orders', $this->rows($told, 'costs')['goods']['known']);
    }

    /** Scenario of a return in part after three weeks: it belongs to the order of May in this list and to June in the figure of returns. */
    #[Test]
    public function what_came_back_three_weeks_later_is_taken_off_its_order_and_stands_in_its_own_month_too(): void
    {
        $this->sold('1', '100', ['placed_at' => '2026-05-20T09:00:00Z'], [['cost' => '20', 'quantity' => 2, 'total' => '100', 'returned_quantity' => 1]]);
        $this->takeIn($this->of['store'], 'returns', [['key' => 'r1', 'order_key' => '1', 'kind' => 'return', 'stage' => 'refunded', 'currency' => 'KWD', 'amount' => '50', 'is_restocked' => true, 'made_at' => '2026-06-10T09:00:00Z', 'closed_at' => '2026-06-11T09:00:00Z',
            'children' => ['return_lines' => [['key' => 'a', 'line_key' => 'l0', 'sku' => 'SKU-1', 'quantity' => 1, 'amount' => '50', 'condition' => 'sellable']]]]]);
        $this->feeOf('ch-1', '1', '100', '3');

        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $rows = $this->rows($told = $this->opens('commerce.orders'), 'orders');

        $this->assertSame(['50.000', '~27.000', '~54.00'], array_values(array_intersect_key($rows['order-'.$this->idOf('1')], array_flip(['kept', 'left', 'share']))));
        $this->assertSame('50.000', $this->tiles($told)['store_given_back_of_orders']);
        $this->assertSame(['0.000', '50.000'], [$this->said('store_refunded', $this->ours), $this->said('store_refunded', $this->ours, from: '2026-06-01', to: '2026-06-30')]);
    }

    #[Test]
    public function cash_that_was_never_paid_because_the_parcel_came_back_is_no_sale_and_its_ways_are_still_paid(): void
    {
        $this->sold('1', '80', ['pay_way' => 'cod', 'payment_state' => 'unpaid', 'state' => 'shipped'], [['cost' => '30', 'total' => '80']]);
        $this->takeIn($this->of['carrier'], 'parcels', [
            ['key' => 't1', 'order_key' => '1', 'order_number' => '1', 'direction' => 'out', 'state' => 'returned', 'made_at' => '2026-05-10T12:00:00Z', 'price' => '1.500', 'currency' => 'KWD', 'cod_amount' => '80', 'cod_currency' => 'KWD'],
            ['key' => 't2', 'order_key' => '1', 'order_number' => '1', 'direction' => 'back', 'state' => 'delivered', 'made_at' => '2026-05-14T12:00:00Z', 'price' => '1.000', 'currency' => 'KWD'],
        ]);

        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $row = $this->rows($this->opens('commerce.orders'), 'orders')['order-'.$this->idOf('1')];

        $this->assertSame(['0.000', '~-2.500'], [$row['kept'], $row['left']]);
    }

    #[Test]
    public function the_tax_is_no_part_of_a_sale_whether_the_price_has_it_inside_or_beside(): void
    {
        $this->sold('1', '105', ['tax' => '5', 'is_tax_inside' => true], [['cost' => '40', 'total' => '105']]);
        $this->sold('2', '105', ['tax' => '5', 'is_tax_inside' => false], [['cost' => '40', 'total' => '100']]);
        $this->sold('3', '105', ['tax' => null, 'is_tax_inside' => null], [['cost' => '40', 'total' => '105']]);
        $rows = $this->rows($this->opens('commerce.orders'), 'orders');

        $this->assertSame(['100.000', '100.000', '~105.000'], array_map(fn (string $key): string => $rows['order-'.$this->idOf($key)]['kept'], ['1', '2', '3']));
    }

    #[Test]
    public function whoever_may_not_see_profit_sees_the_orders_and_no_cost_of_them(): void
    {
        $this->sold('1', '100', lines: [['cost' => '60', 'total' => '100']]);
        $reader = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE], [$this->books['ours']->id]);
        $told = $this->opens('commerce.orders', ['sort' => 'left'], $reader);

        $this->assertSame(['order', 'store', 'day', 'state', 'ordered', 'kept'], array_keys($this->rows($told, 'orders')['order-'.$this->idOf('1')]));
        $this->assertNull($this->block($told, 'costs'));
        $this->assertStringNotContainsString('60.000', json_encode($told, JSON_THROW_ON_ERROR));
        $this->assertArrayNotHasKey('left', $this->tiles($told));
    }

    #[Test]
    public function another_company_with_the_same_keys_changes_nothing_here(): void
    {
        $this->sold('1', '100', lines: [['cost' => '60', 'total' => '100']]);
        $this->sold('1', '900', lines: [['cost' => '10', 'total' => '900']], in: $this->sources($this->theirs)['store']);

        $told = $this->opens('commerce.orders', by: $this->owner);
        $this->assertSame(['~40.000', '100.000'], array_values(array_intersect_key($this->tiles($told), array_flip(['left', 'store_sales_kept']))));
        $this->assertCount(1, $this->rows($told, 'orders'));
    }
}
