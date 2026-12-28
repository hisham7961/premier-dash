<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Marketing;

use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** One company, one month: what marketing says is left of the sales is what commerce says, less the advertising. */
final class WhatIsLeftOfTheSalesTest extends TestCase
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
        $this->takeIn($this->of['ads'], 'campaigns', [['key' => 'c1', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on']]);
        $this->takeIn($this->of['ads'], 'ad_days', [['key' => 'd1', 'on_day' => '2026-05-10', 'campaign_key' => 'c1', 'spend' => '10', 'currency' => 'KWD', 'is_final' => true]]);
    }

    /** Somebody paid 100, cancelled and got it back. It was no sale, so what it gave back is taken off no other. */
    #[Test]
    public function an_order_that_was_paid_cancelled_and_given_back_takes_nothing_off_the_others(): void
    {
        $this->sold('1', '100', [], [['cost' => '40', 'total' => '100']]);
        $this->sold('2', '100', ['state' => 'cancelled', 'payment_state' => 'refunded'], [['cost' => '40', 'total' => '100']]);
        $this->takeIn($this->of['store'], 'returns', [['key' => 'r2', 'order_key' => '2', 'kind' => 'cancellation', 'stage' => 'refunded', 'currency' => 'KWD', 'amount' => '100', 'made_at' => '2026-05-11T09:00:00Z', 'closed_at' => '2026-05-11T09:00:00Z']]);

        [$left, $pays] = $this->marketing();
        // 100 were sold, 40 went for the goods and 10 for advertising. Nothing was lost to a dispute, and that is said too.
        self::assertSame(['from' => '100.000', 'store_given_back_of_orders' => '0.000', 'store_goods_cost' => '-40.000', 'store_marketplace_fees' => '0.000', 'store_way_back_cost' => '0.000', 'store_lost_to_disputes' => '0.000', 'ad_spend' => '-10.000', 'to' => '50.000'], $left);
        self::assertSame('60', self::whole($pays['margin']));
        self::assertSame('60.000', $this->ofCommerce());
    }

    /** Two were sold for 100 and 15 of tax, one came back whole into the shop. */
    #[Test]
    public function what_was_given_back_and_what_was_sold_are_both_told_without_the_tax(): void
    {
        $this->sold('1', '115', ['tax' => '15'], [['cost' => '40', 'total' => '115', 'tax' => '15']]);
        $this->sold('2', '115', ['tax' => '15'], [['cost' => '40', 'total' => '115', 'tax' => '15', 'returned_quantity' => 1]]);
        $this->takeIn($this->of['store'], 'returns', [['key' => 'r2', 'order_key' => '2', 'kind' => 'return', 'stage' => 'refunded', 'currency' => 'KWD', 'amount' => '115', 'is_restocked' => true, 'made_at' => '2026-05-12T09:00:00Z', 'closed_at' => '2026-05-12T09:00:00Z',
            'children' => ['return_lines' => [['key' => 'a', 'line_key' => 'l0', 'sku' => 'SKU-1', 'quantity' => 1, 'amount' => '115', 'condition' => 'sellable']]]]]);

        [$left, $pays] = $this->marketing();
        self::assertSame(['from' => '200.000', 'store_given_back_of_orders' => '-100.000', 'store_goods_cost' => '-40.000', 'store_marketplace_fees' => '0.000', 'store_way_back_cost' => '0.000', 'store_lost_to_disputes' => '0.000', 'ad_spend' => '-10.000', 'to' => '50.000'], $left);
        // Of 200 that were ordered 60 are left: what an ordered dinar may cost in advertising.
        self::assertSame('30', self::whole($pays['margin']));
        self::assertSame('60.000', $this->ofCommerce());
    }

    #[Test]
    public function what_a_marketplace_keeps_is_a_cost_of_the_sale_as_the_goods_are(): void
    {
        $market = $this->giveSource($this->accountOf($this->ours, 'invented_market'), $this->ours, 'marketplace', 'market-1');
        $this->sold('m-1', '120', [], [['cost' => '40', 'total' => '120']], $market);
        $this->takeIn($market, 'payouts', [['key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-20', 'amount' => '90', 'currency' => 'KWD', 'children' => ['payout_items' => [
            ['key' => 'a', 'kind' => 'charge', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '120', 'currency' => 'KWD'], ['key' => 'b', 'kind' => 'commission', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '-18', 'currency' => 'KWD'],
            ['key' => 'c', 'kind' => 'fulfilment', 'for_kind' => 'order', 'for_key' => 'm-1', 'amount' => '-12', 'currency' => 'KWD'],
        ]]]]);

        [$left] = $this->marketing();
        self::assertSame(['-18.000', '40.000'], [$left['store_marketplace_fees'], $left['to']]);
        self::assertSame('50.000', $this->ofCommerce());
    }

    /** @return array{0: array<string, ?string>, 1: array<string, ?string>} the steps of what is left that are told, and what advertising has to bring; without the sign of a guess */
    private function marketing(): array
    {
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
        $page = $this->opens('marketing.overview', ['currency' => 'KWD'], $this->owner);
        $left = $this->block($page, 'left');
        $plain = static fn (?string $one): string => ltrim((string) $one, '~');
        $steps = array_filter(array_map(static fn (array $one): string => $plain(self::short($one)), array_column($left['steps'], 'value', 'key')), static fn (string $one): bool => ! str_starts_with($one, 'none'));

        return [['from' => $plain(self::short($left['from']['value'])), ...array_filter($steps), 'to' => $plain(self::short($left['to']['value']))], array_map($plain, $this->tiles($page, 'pays'))];
    }

    private static function whole(string $number): string
    {
        return (string) BigDecimal::of($number)->strippedOfTrailingZeros();
    }

    private function ofCommerce(): string
    {
        return ltrim((string) $this->tiles($this->opens('commerce.selling', ['currency' => 'KWD'], $this->owner))['left'], '~');
    }
}
