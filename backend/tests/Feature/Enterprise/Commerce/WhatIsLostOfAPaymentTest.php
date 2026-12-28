<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Commerce;

use App\Models\FabricTie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MirroredBooks;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\SellsAndCosts;
use Tests\TestCase;

/** What a payment company kept, gave back or lost of a payment is taken off the orders it was made for: all of it, once, and each its part. */
final class WhatIsLostOfAPaymentTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use SellsAndCosts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShops();
        $this->everythingIsReadSince('2026-01-01');
    }

    /** 100 - 30 - 40 - 2 = 28, whoever tells of the 30, and also where the shop tells of them too. */
    #[Test]
    #[TestWith(['30', false, false])]
    #[TestWith([null, true, false])]
    #[TestWith(['30', true, false])]
    #[TestWith([null, true, true])]
    public function what_was_given_back_goes_off_once_whether_the_payment_a_refund_or_the_shop_tells_of_it(?string $withThePayment, bool $asARefund, bool $byTheShop): void
    {
        $this->sold('1', '100', ['channel' => 'shop'], [['cost' => '40', 'total' => '100']]);
        $this->taken('ch-1', '100', '2', ['order_key' => '1', 'order_number' => '1', 'refunded' => $withThePayment]);
        ! $asARefund || $this->givenBack('re-1', '30', ['charge_key' => 'ch-1']);
        ! $byTheShop || $this->takeIn($this->of['store'], 'returns', [['key' => 'back-1', 'order_key' => '1', 'kind' => 'return', 'stage' => 'refunded', 'currency' => 'KWD', 'made_at' => '2026-05-12T09:00:00Z', 'amount' => '30', 'children' => ['return_lines' => [['key' => 'a', 'line_key' => 'l0', 'quantity' => 1]]]]]);
        $this->settled();

        $this->assertSame(['70.000', '~28.000'], $this->keptAndLeft()['1']);
        $this->assertSame('30.000', $this->said('store_given_back_of_orders', $this->ours));
    }

    /** The payer says of neither which payment it was: the sale may be less than it looks. */
    #[Test]
    public function a_refund_that_names_no_payment_makes_the_sales_of_its_payer_unsure(): void
    {
        $this->sold('1', '100', ['channel' => 'shop'], [['cost' => '40', 'total' => '100']]);
        $this->taken('ch-1', '100', '2', ['order_key' => '1', 'order_number' => '1']);
        $this->givenBack('re-1', '30');
        $this->settled();

        $this->assertSame(['~100.000', '~58.000'], $this->keptAndLeft()['1']);
    }

    /** 300 paid with a fee of 6 for orders of 100 and 200, of which 50 came back: 6 and 50 are taken off all of them together. */
    #[Test]
    public function a_payment_for_two_orders_costs_and_gives_back_what_it_did_and_not_that_for_each(): void
    {
        $this->paidTogether(['1' => '100', '2' => '200']);
        $this->taken('ch-1', '300', '6', ['invoice_number' => 'B-1', 'refunded' => '50']);
        $this->settled();

        $this->assertSame('6.000', $this->said('payment_fees', $this->ours));
        $this->assertSame('6.000', $this->said('store_payment_fees', $this->ours));
        $this->assertSame('50.000', $this->said('store_given_back_of_orders', $this->ours));
        // 100 - 16.667 - 40 - 2 and 200 - 33.333 - 40 - 4.
        $this->assertEqualsCanonicalizing([['83.333', '~41.333'], ['166.667', '~122.667']], array_values($this->keptAndLeft()));
    }

    /** Three orders of 100 and a fee of 1: 0.333, 0.333 and what is left of it. */
    #[Test]
    public function the_parts_of_a_payment_come_to_the_whole_of_it(): void
    {
        $this->paidTogether(['1' => '100', '2' => '100', '3' => '100']);
        $this->taken('ch-1', '300', '1', ['invoice_number' => 'B-1', 'refunded' => '0']);
        $this->settled();

        $this->assertSame('1.000', $this->said('store_payment_fees', $this->ours));
        $this->assertEqualsCanonicalizing(['~59.667', '~59.667', '~59.666'], array_column($this->keptAndLeft(), 1));
    }

    /** Two orders of one invoice that is not their sum: how much of the payment is whose is not known, and neither is its fee. */
    #[Test]
    public function a_payment_nobody_can_divide_leaves_its_fee_unknown_for_its_orders(): void
    {
        $this->paidTogether(['1' => '100', '2' => '200']);
        $this->taken('ch-1', '300', '6', ['invoice_number' => 'B-1', 'refunded' => '50']);
        $this->settled();
        FabricTie::query()->withoutGlobalScopes()->where('from_kind', 'order')->where('to_kind', 'invoice')->update(['amount' => null]);

        $this->assertStringStartsWith('none', $this->said('store_payment_fees', $this->ours));
        $this->assertSame(['~100.000', '~60.000'], $this->keptAndLeft()['1']);
    }

    /** 100 - 40 - 2 - (100 + 5) = -47. What was won back or was given back before is not lost again. */
    #[Test]
    #[TestWith([['state' => 'lost'], '105.000', '-47.000'])]
    #[TestWith([['state' => 'lost', 'recovered' => '20'], '85.000', '-27.000'])]
    #[TestWith([['state' => 'won'], '5.000', '53.000'])]
    public function a_payment_a_dispute_took_is_a_cost_of_its_order_and_no_return(array $dispute, string $lost, string $left): void
    {
        $this->sold('1', '100', ['channel' => 'shop'], [['cost' => '40', 'total' => '100']]);
        $this->taken('ch-1', '100', '2', ['order_key' => '1', 'order_number' => '1', 'refunded' => '0']);
        $this->disputed('ch-1', '100', $dispute);
        $this->settled();

        $this->assertSame(['100.000', '~'.$left], $this->keptAndLeft()['1']);
        $this->assertSame($lost, $this->said('store_lost_to_disputes', $this->ours));
        $this->assertSame($left, $this->tiles($this->opens('commerce.orders'))['left']);
    }

    #[Test]
    public function a_dispute_that_is_not_over_is_named_and_not_taken_for_nothing(): void
    {
        $this->sold('1', '100', ['channel' => 'shop'], [['cost' => '40', 'total' => '100']]);
        $this->taken('ch-1', '100', '2', ['order_key' => '1', 'order_number' => '1', 'refunded' => '0']);
        $this->disputed('ch-1', '100', ['state' => 'open', 'closed_at' => null]);
        $this->settled();

        $this->assertSame('~58.000', $this->keptAndLeft()['1'][1]);
        $this->assertStringStartsWith('none', $this->said('store_lost_to_disputes', $this->ours));
        $this->assertStringContainsString('Lost to disputes', (string) array_values($this->rows($this->opens('commerce.orders'), 'orders'))[0]['unknown']);
    }

    /** @param  array<string, string>  $orders  total by key, all on one invoice */
    private function paidTogether(array $orders): void
    {
        foreach ($orders as $key => $total) {
            $this->sold((string) $key, $total, ['channel' => 'shop', 'refs' => ['invoice' => 'B-1']], [['cost' => '40', 'total' => $total]]);
        }

        (new MirroredBooks($this->books['ours'], 70000))->invoice('B-1', '2026-05-10', ['untaxed' => array_sum($orders).'.000', 'invoice_origin' => implode(',', array_keys($orders))]);
    }

    /** @param  array<string, mixed>  $as */
    private function taken(string $key, string $amount, string $fee, array $as): void
    {
        $this->assertSame([], $this->takeIn($this->of['gateway'], 'charges', [['key' => $key, 'state' => 'captured', 'amount' => $amount, 'captured' => $amount, 'fee' => $fee, 'currency' => 'KWD', 'made_at' => '2026-05-10T09:05:00Z', ...array_filter($as, static fn (mixed $one): bool => $one !== null)]])->refused);
    }

    /** @param  array<string, mixed>  $as */
    private function givenBack(string $key, string $amount, array $as = []): void
    {
        $this->assertSame([], $this->takeIn($this->of['gateway'], 'refunds', [['key' => $key, 'state' => 'done', 'amount' => $amount, 'currency' => 'KWD', 'made_at' => '2026-05-12T09:05:00Z', ...$as]])->refused);
    }

    /** @param  array<string, mixed>  $as */
    private function disputed(string $charge, string $amount, array $as): void
    {
        $this->assertSame([], $this->takeIn($this->of['gateway'], 'disputes', [['key' => 'd-1', 'charge_key' => $charge, 'amount' => $amount, 'fee' => '5', 'currency' => 'KWD', 'opened_at' => '2026-05-12T09:05:00Z', 'closed_at' => '2026-05-20T09:05:00Z', ...$as]])->refused);
    }

    private function settled(): void
    {
        $this->tied($this->ours, '2026-05-01', '2026-06-14');
    }

    /** @return array<string, array{?string, ?string}> by the key of the order at the store. Nobody tells of advertising here, so what is left of one order is always before it. */
    private function keptAndLeft(): array
    {
        $keys = DB::table('fabric_orders')->pluck('key', 'id');

        return collect($this->rows($this->opens('commerce.orders'), 'orders'))->mapWithKeys(static fn (array $row, string $key): array => [$keys[(int) substr($key, 6)] => [$row['kept'], $row['left']]])->all();
    }
}
