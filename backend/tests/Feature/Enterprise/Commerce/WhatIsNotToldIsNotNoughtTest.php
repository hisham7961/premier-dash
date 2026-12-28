<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Commerce;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** What part of the orders does not tell, or tells later, or tells elsewhere: it is named, and no price, margin or loss looks better for it. */
final class WhatIsNotToldIsNotNoughtTest extends TestCase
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
        $this->everythingIsReadSince('2024-01-01');
    }

    /** Four orders of 100 whose goods cost 85. One of them was settled and paid a fee of 20. */
    private function oneOfFourIsSettled(): void
    {
        $this->offers($this->of['store'], 'art', ['price' => '100', 'is_tax_inside' => false]);

        foreach (['1', '2', '3', '4'] as $key) {
            $this->sold($key, '100', ['channel' => 'shop'], [['product_key' => 'art', 'sku' => null, 'name' => 'Article art', 'cost' => '85', 'total' => '100']]);
        }

        $this->feeOf('ch-1', '1', '100', '20');
        $this->findThings($this->ours, 'product');
        $this->settledUntilNow();
    }

    private function settledUntilNow(): void
    {
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
    }

    /** @return array<string, array<string, ?string>> the orders by their key at the store */
    private function orders(array $question = []): array
    {
        $keys = DB::table('fabric_orders')->pluck('key', 'id');

        return collect($this->rows($this->opens('commerce.orders', $question), 'orders'))->mapWithKeys(static fn (array $row, string $key): array => [$keys[(int) substr($key, 6)] => $row])->all();
    }

    /** @param  array<string, mixed>  $as */
    private function cameBack(string $order, array $as): void
    {
        $this->assertSame([], $this->takeIn($this->of['store'], 'returns', [[
            'key' => 'back-'.$order, 'order_key' => $order, 'kind' => 'return', 'stage' => 'received', 'currency' => 'KWD', 'made_at' => '2026-05-12T09:00:00Z', 'is_restocked' => true,
            'children' => ['return_lines' => [['key' => 'a', 'line_key' => 'l0', 'quantity' => 1, 'condition' => 'sellable']]], ...$as,
        ]])->refused);
    }

    /** 400 - 340 - 20 = 40, before the fees of three orders. */
    #[Test]
    public function a_fee_told_for_one_order_of_four_is_named_as_not_told_for_the_other_three(): void
    {
        $this->oneOfFourIsSettled();
        $store = array_values($this->rows($this->opens('commerce.selling'), 'stores'))[0];
        $told = $this->opens('commerce.orders');
        $tile = collect($this->block($told, 'at_a_glance')['tiles'])->firstWhere('key', 'left')['value'];

        $this->assertSame(['~40.000', 'Payment fee (3 of 4 orders)'], [$store['left'], $store['unknown']]);
        $this->assertSame('Payment fee is not told for 3 of 4 and is taken off for the others alone.', $tile['basis']);
        $this->assertSame('A cost is not known, or not for every order, so this is what is left before the rest of it.', self::short($this->block($told, 'from_sale_to_left')['says']));
        $taken = array_values($this->rows($this->opens('commerce.channels'), 'taken_by_costs'))[0];
        $this->assertSame(['~5.00', 'Payment fee (3 of 4 orders)'], [$taken['payment_fee'], $taken['unknown']]);

        foreach (['2', '3', '4'] as $key) {
            $this->feeOf('ch-'.$key, $key, '100', '20');
        }

        $this->settledUntilNow();
        $store = array_values($this->rows($this->opens('commerce.selling'), 'stores'))[0];
        $this->assertSame(['-20.000', 'Every cost is known'], [$store['left'], $store['unknown']]);
    }

    /** The settled order paid 20 of 100. At that rate 85 needs a price of 106.25, and at 100 five of a hundred are lost. */
    #[Test]
    public function a_price_is_judged_by_the_fees_of_the_orders_that_were_settled_and_says_how_many_they_are(): void
    {
        $this->oneOfFourIsSettled();
        $told = $this->opens('commerce.prices');
        $price = array_values($this->rows($told, 'price_list'))[0];

        $this->assertSame(['~20.00', '~106.250', '~-5.00'], [$price['fees'], $price['even'], $price['margin']]);
        $this->assertSame('~1', $this->tiles($told)['under']);
        $this->assertSame('Rests on the fees of 1 of 4 orders. The others are not settled yet.', $this->block($told, 'price_list')['rows'][0]['cells']['margin']['basis']);

        $audit = $this->opens('commerce.audit', ['state' => 'below_cost']);
        $found = array_values($this->rows($audit, 'findings'));
        $this->assertCount(1, $found);
        $this->assertSame(['~80.000', '85.000', 'Orders: 4'], [$found[0]['is'], $found[0]['against'], $found[0]['rests_on']]);
        $this->assertSame('Of some orders the fees are not told yet, so more may have been sold below cost.', $this->rows($audit, 'looked')['below_cost']['why']);
    }

    /** One order of 200 was settled and 30 were taken, one of 100 was not. */
    #[Test]
    public function what_a_marketplace_takes_of_a_hundred_is_read_from_the_orders_it_settled(): void
    {
        $market = $this->giveSource($this->accountOf($this->ours, 'invented_market'), $this->ours, 'marketplace', 'market-1');
        $this->sold('m-1', '200', [], [['cost' => '110', 'total' => '200']], $market);
        $this->sold('m-2', '100', [], [['cost' => '50', 'total' => '100']], $market);
        $this->takeIn($market, 'payouts', [['key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-20', 'amount' => '170', 'currency' => 'KWD', 'children' => ['payout_items' => [
            ['key' => 'a', 'kind' => 'charge', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '200', 'currency' => 'KWD'], ['key' => 'b', 'kind' => 'commission', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '-30', 'currency' => 'KWD'],
        ]]]]);
        $this->settledUntilNow();
        $told = $this->opens('commerce.marketplaces');

        $this->assertSame(['~15.00', '~15.00'], [$this->tiles($told)['fee_share'], array_values($this->rows($told, 'marketplaces'))[0]['share']]);
    }

    /** Sold for 100 at a cost of 60: 40 are left until the 100 are given back, and nothing after. What was exchanged costs one piece as before. */
    #[Test]
    public function goods_leave_the_cost_of_an_order_together_with_their_money_and_never_before_it(): void
    {
        foreach (['waits' => [], 'swapped' => ['kind' => 'exchange'], 'refunded' => ['stage' => 'refunded', 'amount' => '100'], 'untold' => ['stage' => 'refunded', 'amount' => null]] as $key => $as) {
            $this->sold($key, '100', lines: [['cost' => '60', 'total' => '100']]);
            $this->cameBack($key, $as);
        }

        $orders = $this->orders();
        $this->assertSame([['100.000', '~40.000'], ['100.000', '~40.000'], ['0.000', '~0.000'], ['~100.000', '~40.000']], array_map(static fn (string $key): array => [$orders[$key]['kept'], $orders[$key]['left']], ['waits', 'swapped', 'refunded', 'untold']));

        $articles = $this->tiles($this->opens('commerce.products'));
        $this->assertSame(['300.000', '120.000', '40.00'], [$articles['store_article_sales'], $articles['store_article_profit'], $articles['store_article_margin']]);
        // All four pieces came back, whatever became of their money.
        $this->assertSame('100.00', $this->said('store_article_back_rate', $this->ours));
    }

    /** Two pieces of 50 at a cost of 30. Both came back and the payment company gave 50 back: one of them is out, so 50 - 30 - 2 are left. */
    #[Test]
    public function what_the_payment_company_gave_back_covers_so_many_of_the_pieces_that_came_back(): void
    {
        $this->sold('two', '100', lines: [['cost' => '30', 'quantity' => 2, 'total' => '100']]);
        $this->cameBack('two', ['children' => ['return_lines' => [['key' => 'a', 'line_key' => 'l0', 'quantity' => 2, 'condition' => 'sellable']]]]);
        $this->takeIn($this->of['gateway'], 'charges', [['key' => 'c', 'state' => 'captured', 'amount' => '100', 'captured' => '100', 'refunded' => '50', 'fee' => '2', 'currency' => 'KWD', 'made_at' => '2026-05-10T09:05:00Z', 'order_key' => 'two', 'order_number' => 'two']]);
        // Paid by card, and the carrier brings it back: nobody has given the money back yet.
        $this->sold('turned', '100', lines: [['cost' => '60', 'total' => '100']]);
        $this->takeIn($this->of['carrier'], 'parcels', [['key' => 't1', 'order_key' => 'turned', 'order_number' => 'turned', 'direction' => 'out', 'state' => 'returned', 'made_at' => '2026-05-10T12:00:00Z', 'price' => '1.500', 'currency' => 'KWD']]);
        $this->settledUntilNow();

        $orders = $this->orders();
        $this->assertSame([['50.000', '~18.000'], ['100.000', '~38.500']], [[$orders['two']['kept'], $orders['two']['left']], [$orders['turned']['kept'], $orders['turned']['left']]]);
        $articles = $this->tiles($this->opens('commerce.products'));
        $this->assertSame(['150.000', '60.000'], [$articles['store_article_sales'], ltrim($articles['store_article_profit'], '~')]);
    }

    /** 115 with 15 of tax inside, for goods of 100: nothing is left. */
    #[Test]
    public function a_line_that_tells_no_tax_bears_its_part_of_the_tax_of_its_order(): void
    {
        $this->sold('1', '115', ['tax' => '15', 'is_tax_inside' => true], [['cost' => '100', 'total' => '115', 'tax' => null]]);
        $articles = $this->tiles($told = $this->opens('commerce.products'));
        $sales = collect($this->block($told, 'at_a_glance')['tiles'])->firstWhere('key', 'store_article_sales')['value'];

        $this->assertSame(['~100.000', '~0.000', '~0.00'], [$articles['store_article_sales'], $articles['store_article_profit'], $articles['store_article_margin']]);
        $this->assertSame('For 1 of 1 lines the tax is told on the order alone, and its part of it was taken off.', $sales['basis']);
        $this->assertSame('100.000', $this->orders()['1']['kept']);
    }

    /** Lines of 69 with 9 of tax told and of 50 without a word: the whole tax of the order is told, so 60 and 50 were sold. */
    #[Test]
    public function a_line_without_a_tax_bears_none_where_the_other_lines_tell_all_of_it(): void
    {
        $this->sold('1', '119', ['tax' => '9', 'is_tax_inside' => true], [['total' => '69', 'tax' => '9'], ['total' => '50', 'tax' => null, 'product_key' => 'p2', 'sku' => 'SKU-2']]);

        $this->assertSame('~110.000', $this->tiles($this->opens('commerce.products'))['store_article_sales']);
    }

    /** An article whose cost of 100 stands in the books in a currency of its own, sold for 20, beside orders that left 60 and 5 of a hundred. */
    private function goodsPaidIn(string $currency): void
    {
        $books = $this->mirror('ours');
        $books->rate('USD', '2026-05-08', '3');
        $id = $books->product('Import');
        DB::table('products')->where('id', $id)->orWhere('odoo_id', $id)->update(['default_code' => 'FX-1', 'standard_price' => '100', 'currency_code' => $currency]);
        $this->offers($this->of['store'], 'fx', ['sku' => 'FX-1']);
        $this->sold('dear', '20', lines: [['product_key' => 'fx', 'sku' => 'FX-1', 'name' => 'Import', 'total' => '20']]);
        $this->sold('fine', '100', lines: [['cost' => '40', 'total' => '100']]);
        $this->sold('thin', '100', lines: [['cost' => '95', 'total' => '100']]);
        $this->findThings($this->ours, 'product');
    }

    /** At three dollars for a dinar the goods cost 33.333, so -13.333 are left. */
    #[Test]
    public function orders_stand_by_what_they_left_also_where_their_goods_are_paid_in_another_currency(): void
    {
        $this->goodsPaidIn('USD');

        $this->assertSame(['dear', 'thin', 'fine'], array_map(strval(...), array_keys($told = $this->orders(['sort' => 'left']))));
        $this->assertSame('~-13.333', $told['dear']['left']);
        $this->assertSame(['fine', 'thin', 'dear'], array_map(strval(...), array_keys($this->orders(['sort' => '-left']))));
    }

    #[Test]
    public function an_order_whose_goods_nobody_can_turn_into_its_currency_stands_last_both_ways(): void
    {
        $this->goodsPaidIn('JPY');

        $this->assertSame(['dear', 'dear'], [array_key_last($this->orders(['sort' => 'left'])), array_key_last($this->orders(['sort' => '-left']))]);
    }

    /** 80 at the door, goods of 30, a way of 1.500. What the carrier keeps for the cash is known with its statement: 0.750. */
    #[Test]
    public function what_a_carrier_keeps_for_the_cash_is_not_known_before_its_statement_names_the_parcel(): void
    {
        $this->sold('1', '80', ['pay_way' => 'cod', 'state' => 'delivered'], [['cost' => '30', 'total' => '80']]);
        $this->takeIn($this->of['carrier'], 'parcels', [['key' => 't1', 'order_key' => '1', 'order_number' => '1', 'direction' => 'out', 'state' => 'delivered', 'made_at' => '2026-05-10T12:00:00Z', 'price' => '1.500', 'currency' => 'KWD', 'cod_amount' => '80', 'cod_currency' => 'KWD']]);
        $this->settledUntilNow();
        $told = $this->opens('commerce.orders');

        $this->assertSame(['none: nobody_recorded_it', '0 of 1 orders'], [$this->rows($told, 'costs')['payment_fee']['amount'], $this->rows($told, 'costs')['payment_fee']['known']]);
        $this->assertStringContainsString('Payment fee', $this->orders()['1']['unknown']);

        $this->takeIn($this->of['carrier'], 'payouts', [['key' => 'cod-1', 'state' => 'paid', 'made_on' => '2026-05-20', 'amount' => '79.250', 'currency' => 'KWD', 'children' => ['payout_items' => [
            ['key' => 'a', 'kind' => 'cod', 'for_kind' => 'parcel', 'for_key' => 't1', 'amount' => '80', 'currency' => 'KWD'], ['key' => 'b', 'kind' => 'fee', 'for_kind' => 'parcel', 'for_key' => 't1', 'amount' => '-0.750', 'currency' => 'KWD'],
        ]]]]);
        $this->settledUntilNow();
        $this->assertSame('0.750', $this->rows($this->opens('commerce.orders'), 'costs')['payment_fee']['amount']);
    }

    /** Spring spent 15 for two orders, one that names it and one that gives its key. Autumn spent 30 for one sale that two sources tell of. */
    #[Test]
    public function what_a_campaign_spent_is_put_to_its_orders_once(): void
    {
        $market = $this->giveSource($this->accountOf($this->ours, 'invented_market'), $this->ours, 'marketplace', 'market-1');
        $this->takeIn($this->of['ads'], 'campaigns', [['key' => 'c1', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on'], ['key' => 'c2', 'level' => 'campaign', 'name' => 'Autumn', 'state' => 'on']]);
        $this->takeIn($this->of['ads'], 'ad_days', [['key' => 'd1', 'on_day' => '2026-05-10', 'campaign_key' => 'c1', 'spend' => '15', 'currency' => 'KWD'], ['key' => 'd2', 'on_day' => '2026-05-10', 'campaign_key' => 'c2', 'spend' => '30', 'currency' => 'KWD']]);
        $lines = [['cost' => '40', 'total' => '100']];
        $this->sold('1', '100', ['came_campaign' => 'Spring'], $lines);
        $this->sold('2', '100', ['came_campaign' => 'c1'], $lines);
        $this->sold('m-9', '100', ['came_campaign' => 'Autumn'], $lines, $market);
        $this->sold('9', '100', ['came_campaign' => 'Autumn', 'refs' => ['marketplace' => 'm-9']], $lines);

        $orders = $this->orders();
        ksort($orders);
        $this->assertSame([1 => '~52.500', 2 => '~52.500', 9 => '~30.000'], array_map(static fn (array $one): string => $one['left'], $orders));
    }

    #[Test]
    public function a_cost_of_nought_is_taken_for_one_nobody_entered_unless_the_line_is_a_gift(): void
    {
        $this->sold('unset', '100', lines: [['cost' => '0', 'total' => '100']]);
        $this->sold('gift', '100', lines: [['cost' => '60', 'total' => '100'], ['cost' => '0', 'total' => '0', 'is_gift' => true, 'product_key' => 'g', 'sku' => 'G']]);
        $orders = $this->orders();

        $this->assertSame(['none: no_cost_basis', '~40.000'], [$orders['unset']['left'], $orders['gift']['left']]);
        $told = $this->opens('commerce.products');
        $this->assertSame('40.00', ltrim($this->tiles($told)['store_article_margin'], '~'));
    }

    /** 100 less 40 for the goods and twice 2 for the way leave 56. Of the other one half of the way is not known. */
    #[Test]
    public function an_order_that_is_sent_in_two_parcels_is_one_sale_that_bears_the_way_of_both(): void
    {
        foreach (['both' => '2', 'half' => null] as $order => $second) {
            $this->sold($order, '100', lines: [['cost' => '20', 'total' => '60'], ['cost' => '20', 'total' => '40', 'product_key' => 'p2', 'sku' => 'SKU-2']]);
            $parcel = static fn (string $key, string $day, string $state, ?string $price): array => ['key' => "{$order}-{$key}", 'order_key' => $order, 'order_number' => $order, 'direction' => 'out', 'state' => $state, 'made_at' => $day.'T12:00:00Z', 'price' => $price, 'currency' => 'KWD'];
            $this->takeIn($this->of['carrier'], 'parcels', [$parcel('one', '2026-05-10', 'delivered', '2'), $parcel('two', '2026-05-16', 'in_transit', $second)]);
        }

        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $told = $this->opens('commerce.orders');
        $orders = $this->rows($told, 'orders');
        $row = fn (string $key): array => $orders['order-'.$this->idOf($key)];

        $this->assertSame(['200.000', '2'], [$this->tiles($told)['store_sales_kept'], $this->tiles($told)['store_order_count']]);
        $this->assertSame('~56.000', $row('both')['left']);
        $this->assertStringNotContainsString('Delivery', $row('both')['unknown']);
        $this->assertStringContainsString('Delivery', $row('half')['unknown'], 'a way of which one half was told is not told as known');
    }
}
