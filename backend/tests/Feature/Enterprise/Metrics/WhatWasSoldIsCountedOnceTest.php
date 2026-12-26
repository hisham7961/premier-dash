<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Metrics;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/**
 * §5.2 of V7. One order of 300 that was also invoiced, paid and claimed by a platform is told by four sources as four
 * things, each 300, and nowhere as 1,200.
 *
 * | what             | told by  | day        | amount |
 * |------------------|----------|------------|--------|
 * | order 1001       | store    | 2026-05-10 | 300    |
 * | payment pay-1    | gateway  | 2026-05-10 | 300, of it 6 kept as its fee |
 * | claim of act-1   | ads      | 2026-05-10 | 300, for 20 spent |
 * | payout po-1      | gateway  | 2026-05-14 | 294    |
 */
final class WhatWasSoldIsCountedOnceTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_MARKETING, P::FINANCE_VIEW, P::FINANCE_VIEW_BANK_BALANCES, P::SALES_VIEW]);
    }

    #[Test]
    public function an_order_its_payment_and_its_claim_are_three_figures_and_no_sum(): void
    {
        $at = $this->sources($this->ours);
        $this->oneSale($at);
        $this->everythingIsReadSince('2026-01-01');

        $this->mirror('ours')->readEverything()->invoice('INV/2026/1001', '2026-05-10', ['untaxed' => '300']);
        $names = ['store_sales', 'invoiced_revenue', 'captured', 'attributed_revenue', 'settled', 'received', 'payment_fees', 'ad_spend', 'platform_roas'];
        $told = $this->told($names, $this->ours)->totals;

        $this->assertSame([
            'store_sales' => '300.000', 'invoiced_revenue' => '300.000', 'captured' => '300.000', 'attributed_revenue' => '300.000', 'settled' => '294.000',
            'received' => 'none: no_source_tells_it', 'payment_fees' => '6.000', 'ad_spend' => '20.000', 'platform_roas' => '15.00',
        ], array_map(self::inShort(...), array_intersect_key($told, array_flip($names))));
    }

    #[Test]
    public function a_payment_is_settled_too_where_only_the_payout_names_it(): void
    {
        $at = $this->sources($this->ours);
        $charge = static fn (string $key): array => ['key' => $key, 'state' => 'captured', 'amount' => '100', 'captured' => '100', 'fee' => '3', 'net' => '97', 'currency' => 'KWD', 'made_at' => '2026-05-10T10:01:00Z'];
        $payout = static fn (string $key, string $state, string $of): array => ['key' => $key, 'state' => $state, 'made_on' => '2026-05-14', 'amount' => '97', 'currency' => 'KWD', 'children' => ['payout_items' => [['key' => 'i', 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => $of, 'amount' => '100', 'currency' => 'KWD']]]];
        $this->takeIn($at['gateway'], 'charges', [$charge('in-one'), $charge('in-one-that-failed'), $charge('in-none')]);
        $this->takeIn($at['gateway'], 'payouts', [$payout('po-1', 'paid', 'in-one'), $payout('po-2', 'failed', 'in-one-that-failed')]);
        $this->everythingIsReadSince('2026-01-01');

        $this->assertSame('194.000', $this->said('payments_not_settled', $this->ours));
    }

    /** @param  array<string, ConnectSource>  $at */
    private function oneSale(array $at): void
    {
        $this->takeIn($at['store'], 'orders', [[
            'key' => '1001', 'number' => '1001', 'placed_at' => '2026-05-10T10:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'currency' => 'KWD', 'goods' => '300', 'total' => '300', 'tax' => '0', 'is_tax_inside' => false,
        ]]);
        $this->takeIn($at['gateway'], 'charges', [[
            'key' => 'pay-1', 'state' => 'captured', 'way' => 'card', 'amount' => '300', 'captured' => '300', 'fee' => '6', 'net' => '294', 'currency' => 'KWD', 'order_number' => '1001', 'made_at' => '2026-05-10T10:01:00Z', 'payout_key' => 'po-1',
        ]]);
        $this->takeIn($at['gateway'], 'payouts', [[
            'key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-14', 'amount' => '294', 'gross' => '300', 'fees' => '6', 'currency' => 'KWD',
        ]]);
        $this->takeIn($at['ads'], 'ad_days', [[
            'key' => 'd-1', 'on_day' => '2026-05-10', 'campaign_key' => 'c-1', 'currency' => 'KWD', 'spend' => '20', 'shown' => 1000, 'clicks' => 40,
            'children' => ['ad_claims' => [['key' => 'a', 'action' => 'purchase', 'window' => '7d', 'number' => '1', 'value' => '300'], ['key' => 'b', 'action' => 'purchase', 'window' => '28d', 'number' => '1', 'value' => '300']]],
        ]]);
    }
}
