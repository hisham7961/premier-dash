<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise;

use App\Domain\Connect\Adapters\AmazonSeller;
use App\Domain\Connect\Adapters\MagentoOrder;
use App\Domain\Connect\Adapters\NoonOrder;
use App\Domain\Connect\Adapters\Shapes\Amounts;
use App\Domain\Connect\Adapters\Shapes\Holdings;
use App\Domain\Connect\Adapters\Shapes\MyFatoorah;
use App\Domain\Connect\Adapters\Shapes\Parcels;
use App\Domain\Connect\Adapters\Shapes\PayoutSums;
use App\Domain\Connect\Adapters\Shapes\Stripe;
use App\Domain\Connect\Adapters\Shapes\Tabby;
use App\Domain\Connect\Adapters\Shapes\Tamara;
use App\Domain\Connect\Adapters\TrendyolSeller;
use App\Domain\Connect\Adapters\Unexplained;
use App\Domain\Connect\Adapters\WooCommerceOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What payment companies say in words of their own, before it is anybody's figure. */
final class ShapesOfMoneyTest extends TestCase
{
    /** @return array<string, array{0: mixed, 1: mixed, 2: ?int, 3: ?string}> */
    public static function smallest(): array
    {
        return [
            'two places' => [1050, 'usd', null, '10.50'], 'three places' => [1050, 'KWD', null, '1.050'], 'none' => [1050, 'JPY', null, '1050'],
            'as the provider counts it' => [1000, 'ISK', 2, '10.00'], 'what went back' => [-5, 'USD', null, '-0.05'],
            'a fraction of the smallest' => ['10.5', 'USD', null, null], 'no currency' => [1050, null, null, null], 'nothing' => [null, 'USD', null, null], 'a number with a comma lost' => [10.5, 'USD', null, null],
        ];
    }

    #[Test]
    #[DataProvider('smallest')]
    public function an_amount_in_the_smallest_unit_is_read_by_its_currency_or_not_at_all(mixed $given, mixed $currency, ?int $places, ?string $wanted): void
    {
        self::assertSame($wanted, Amounts::ofSmallest($given, $currency, $places));
    }

    #[Test]
    public function a_sum_with_one_part_missing_is_no_sum(): void
    {
        self::assertSame('0.30', Amounts::sum(['0.10', '0.20']));
        self::assertNull(Amounts::sum(['0.10', null]));
        self::assertNull(Amounts::less('1', null));
        self::assertSame(-1, Amounts::compare('9.5', '10'));
    }

    #[Test]
    public function a_payout_is_summed_up_only_where_all_of_it_is_told_in_one_currency(): void
    {
        $one = static fn (string $kind, ?string $amount, ?string $fee = null, string $currency = 'USD'): array => ['kind' => $kind, 'amount' => $amount, 'fee' => $fee, 'currency' => $currency, 'on' => '2026-12-24'];
        $sums = PayoutSums::of([$one('charge', '100.00', '3.00'), $one('refund', '-20.00', '-0.50'), $one('fee', '-1.00'), $one('reserve', '-10.00'), $one('release', '5.00'), $one('dispute', '-7.00', '0')]);

        self::assertSame(['100.00', '3.50', '20.00', '10.00', '5.00', '-7.00'], array_values(array_intersect_key($sums, array_flip(['@gross', '@fees', '@refunds', '@held_back', '@released', '@other']))));
        // Gross less all that was taken from it is what is paid out: 100 - 3.50 - 20 - 10 + 5 - 7.
        self::assertSame('64.50', Amounts::sum(['100.00', '-3.50', '-20.00', '-10.00', '5.00', '-7.00']));
        self::assertSame(['@from', '@to'], array_keys(PayoutSums::of([$one('charge', null)])));
        self::assertSame([], PayoutSums::of([$one('charge', '1'), $one('charge', '1', null, 'EUR')]));
        self::assertSame([], PayoutSums::of([]));
    }

    /** 100 with a fee of 3 and 100 that says none: 197 is not what they come to, and neither is anything else. */
    #[Test]
    public function a_fee_that_is_not_told_leaves_the_payout_without_sums_and_so_do_parts_that_do_not_come_to_it(): void
    {
        $sale = static fn (?string $fee): array => ['kind' => 'charge', 'currency' => 'USD', 'amount' => '100', 'fee' => $fee, 'on' => 5];
        $line = static fn (string $kind, string $amount): array => ['kind' => $kind, 'currency' => 'USD', 'amount' => $amount, 'fee' => null, 'on' => 5];

        self::assertSame(['@from' => 5, '@to' => 5], PayoutSums::of([$sale('3'), $sale(null)]));
        self::assertSame(['@from' => 5, '@to' => 5], PayoutSums::of([$sale('3'), $line('refund', '-20')]));
        // What is a fee or a reserve itself carries none: 100 - 3 - 1 - 0.50 - 10 + 4 = 89.50.
        $whole = [$sale('3'), $line('fee', '-1'), $line('tax', '-0.50'), $line('reserve', '-10'), $line('release', '4')];
        self::assertSame(['@gross' => '100', '@fees' => '4.50', '@refunds' => '0', '@held_back' => '10', '@released' => '4', '@other' => '0', '@from' => 5, '@to' => 5], PayoutSums::of($whole, '89.5'));
        self::assertSame(['@from' => 5, '@to' => 5], PayoutSums::of($whole, '89.4'));
    }

    #[Test]
    public function an_amount_is_held_to_the_bounds_every_number_is_held_to(): void
    {
        foreach (['1e600000000', '1e100', ' 5', '1,5', str_repeat('9', 31), '0x1A', ''] as $given) {
            self::assertSame([null, null, null], [Amounts::sum([$given]), Amounts::sign($given), Amounts::ofSmallest($given, 'usd')], $given);
        }

        self::assertSame(['1500', '15.00'], [Amounts::sum(['1.5e3']), Amounts::ofSmallest('1.5e3', 'usd')]);
    }

    /** Each of these made a number of the text of a store by itself. A dozen characters are enough to fill the memory. */
    #[Test]
    public function no_store_can_ask_for_a_number_that_fills_the_memory(): void
    {
        $much = '1e600000000';
        $trendyol = new TrendyolSeller;
        $before = memory_get_peak_usage();

        self::assertSame('unknown', (new MagentoOrder)->shape('orders', ['grand_total' => $much])[0]['@paid']);
        self::assertSame('paid', (new MagentoOrder)->shape('orders', ['grand_total' => '5.5', 'total_paid' => '5.500'])[0]['@paid']);
        self::assertNull((new NoonOrder)->shape('orders', ['items' => [['delivered_invoice_price' => $much]]])[0]['@total']);
        self::assertNull((new WooCommerceOrder)->shape('orders', ['line_items' => [['subtotal' => '9.00', 'quantity' => $much]]])[0]['line_items'][0]['@piece']);
        self::assertArrayNotHasKey('@total', $trendyol->shape('orders', ['lines' => [['quantity' => 1, 'lineUnitPrice' => $much]]])[0]['lines'][0]);
        self::assertArrayNotHasKey('@amount', $trendyol->shape('returns', ['items' => [['orderLine' => ['price' => $much], 'claimItems' => [['claimItemStatus' => ['name' => 'Accepted']]]]]])[0]);
        self::assertArrayNotHasKey('@items', $trendyol->shape('payouts', ['amount' => '1', '@sold' => [['credit' => $much]]])[0]);
        self::assertArrayNotHasKey('@given_back', (new AmazonSeller)->shape('returns', ['totalAmount' => ['currencyAmount' => $much], 'breakdowns' => [['breakdownType' => 'ProductCharges', 'breakdownAmount' => ['currencyAmount' => $much]]]])[0]);
        self::assertSame([null, null, '1.5'], [Unexplained::of($much, []), Unexplained::of('1', [$much]), Unexplained::of('2', ['0.5'])]);
        self::assertSame([null, null, null, 2268, 1500], [Parcels::grams($much, 'kg'), Parcels::grams('1e20', 'kg'), Parcels::grams('0', 'kg'), Parcels::grams('5', 'lb'), Parcels::grams('1.5', 'kg')]);

        self::assertLessThan(8 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    /** Two payments are counted in the deposit. Whether that means invoices or tries, one that came is too few, and two are enough. */
    #[Test]
    public function a_deposit_of_which_fewer_payments_came_than_it_counts_has_no_items(): void
    {
        $invoice = static fn (string $id, int $tries = 1): array => ['Invoice' => ['Id' => $id, 'PaidDate' => '2026-12-25T10:00:00Z'], 'Transactions' => array_fill(0, $tries, ['Status' => 'SUCCESS', 'PaymentId' => "p{$id}"]), 'Amount' => ['BaseCurrency' => 'KWD', 'ValueInBaseCurrency' => '10', 'ServiceCharge' => '1', 'ServiceChargeVAT' => '0'], 'Deposit' => ['DepositedValue' => '9']];
        $deposit = static fn (?int $counts, array $items): array => (new MyFatoorah)->shape('payouts', ['Deposit' => array_filter(['TransactionsCount' => $counts], is_int(...)), '@items' => $items])[0];

        foreach ([[2, []], [2, [$invoice('1')]], [null, []]] as [$counts, $items]) {
            self::assertSame(['Deposit'], array_keys($deposit($counts, $items)));
        }

        self::assertSame(['20', '2'], array_values(array_intersect_key($deposit(2, [$invoice('1'), $invoice('2')]), ['@gross' => 1, '@fees' => 1])));
        self::assertCount(1, $deposit(2, [$invoice('1', 2)])['@items']);
        self::assertCount(1, $deposit(null, [$invoice('1')])['@items']);
        // The same of Stripe, where the payout itself is the only thing told.
        $stripe = static fn (int $amount): array => (new Stripe)->shape('payouts', ['id' => 'po_1', 'amount' => $amount, 'currency' => 'usd', '@items' => [['type' => 'payout', 'amount' => -$amount]]])[0];
        self::assertArrayNotHasKey('@items', $stripe(500));
        self::assertSame([], $stripe(0)['@items']);
    }

    #[Test]
    public function a_word_that_comes_as_a_list_is_no_word_and_the_rest_of_the_row_stands(): void
    {
        $paid = (new MyFatoorah)->shape('charges', ['Amount' => ['PayCurrency' => 'KWD', 'BaseCurrency' => 'KWD', 'ValueInPayCurrency' => '5'], 'Transactions' => [['Status' => 'SUCCESS']], 'Customer' => ['Mobile' => ['+965', '5000'], 'Email' => ['a']]])[0];
        self::assertSame([null, '5'], [$paid['@who'], $paid['@captured']]);
        $payout = (new Stripe)->shape('payouts', ['id' => 'po_1', 'amount' => 1, 'currency' => 'usd', '@items' => [['id' => 't1', 'type' => ['x'], 'currency' => ['usd'], 'amount' => 1, 'fee' => 0]]])[0];
        self::assertSame(['other', null], [$payout['@items'][0]['kind'], $payout['@items'][0]['currency']]);
        self::assertArrayNotHasKey('@gross', $payout);
    }

    #[Test]
    public function a_customer_of_whom_only_the_code_of_the_country_is_told_is_nobody(): void
    {
        $told = static fn (string $mobile, string $mail = ''): mixed => (new MyFatoorah)->shape('charges', ['Amount' => ['BaseCurrency' => 'KWD'], 'Transactions' => [['Status' => 'FAILED']], 'Customer' => ['Mobile' => $mobile, 'Email' => $mail]])[0]['@who'];

        self::assertNull($told('+965'));
        self::assertNull($told(''));
        self::assertSame('+96550000000', $told('+96550000000'));
        self::assertSame('a@shop.example', $told('+965', 'a@shop.example'));
    }

    #[Test]
    public function an_invoice_nobody_tried_to_pay_is_no_payment_and_one_told_in_another_shape_is_handed_on_to_be_refused(): void
    {
        self::assertSame([], (new MyFatoorah)->shape('charges', ['Amount' => ['BaseCurrency' => 'KWD'], 'Transactions' => []]));
        self::assertSame([['Something' => 'else']], (new MyFatoorah)->shape('charges', ['Something' => 'else']));
        self::assertSame([['something' => 'else']], (new Tabby)->shape('refunds', ['something' => 'else']));
    }

    #[Test]
    public function a_capture_without_an_amount_leaves_open_what_was_captured(): void
    {
        [$row] = (new Tabby)->shape('charges', ['id' => 'p', 'amount' => '10', 'status' => 'CLOSED', 'captures' => [['id' => 'c', 'amount' => '4'], ['id' => 'd']]]);

        self::assertNull($row['@captured']);
        self::assertSame('partly_captured', $row['@state']);
    }

    #[Test]
    public function a_claim_that_was_settled_in_part_goes_on(): void
    {
        $state = static fn (array $told): mixed => (new Tamara)->shape('disputes', $told)[0]['@state'];

        self::assertSame('under_review', $state(['claim_status' => 'under_review', 'sub_status' => 'refunded_from_merchant']));
        self::assertSame('refunded_from_merchant', $state(['claim_status' => 'closed', 'sub_status' => 'refunded_from_merchant']));
        self::assertSame('closed', $state(['claim_status' => 'closed', 'sub_status' => '']));
    }

    #[Test]
    public function a_balance_that_is_not_told_is_no_nought(): void
    {
        $shape = new Holdings(['available' => 'free', 'booked' => 'all']);

        self::assertSame([['@kind' => 'booked', '@amount' => 0]], array_map(static fn (array $one): array => array_intersect_key($one, ['@kind' => 1, '@amount' => 1]), $shape->shape('balances', ['all' => 0, 'free' => null])));
        self::assertSame([['id' => 1]], $shape->shape('movements', ['id' => 1]));
    }
}
