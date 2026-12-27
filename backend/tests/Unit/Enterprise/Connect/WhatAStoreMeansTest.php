<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Connect;

use App\Domain\Connect\Adapters\AmazonSeller;
use App\Domain\Connect\Adapters\NoonOrder;
use App\Domain\Connect\Adapters\ShopifyPayout;
use App\Domain\Connect\Adapters\WooCommerceOrder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** What stands in several places of a store's answer and means one thing. */
final class WhatAStoreMeansTest extends TestCase
{
    /** @param  list<array<string, mixed>>  $refunds */
    #[Test]
    #[TestWith(['processing', null, [], 'unpaid'])]
    #[TestWith(['processing', '', [], 'unpaid'])]
    #[TestWith(['processing', '2026-12-22T08:00:00', [], 'paid'])]
    #[TestWith(['cancelled', null, [], 'unpaid'])]
    #[TestWith(['completed', '2026-12-22T08:00:00', [['id' => 1]], 'partly_refunded'])]
    #[TestWith(['refunded', '2026-12-22T08:00:00', [['id' => 1]], 'refunded'])]
    #[TestWith(['failed', null, [], 'failed'])]
    public function an_order_of_woocommerce_is_paid_by_its_day_of_payment_and_not_by_its_state(string $state, ?string $paid, array $refunds, string $means): void
    {
        self::assertSame($means, (new WooCommerceOrder)->shape('orders', ['status' => $state, 'date_paid_gmt' => $paid, 'refunds' => $refunds])[0]['@paid']);
    }

    #[Test]
    public function a_cart_at_the_checkout_is_no_order_and_an_answer_without_the_day_says_nothing(): void
    {
        self::assertSame([], (new WooCommerceOrder)->shape('orders', ['status' => 'checkout-draft', 'date_paid_gmt' => null]));
        self::assertSame([['status' => 'completed']], (new WooCommerceOrder)->shape('orders', ['status' => 'completed']));
    }

    #[Test]
    public function a_movement_at_amazon_is_taken_apart_only_where_its_parts_are_the_whole(): void
    {
        $part = static fn (string $type, string $amount, array ...$below): array => ['breakdownType' => $type, 'breakdownAmount' => ['currencyAmount' => $amount], 'breakdowns' => $below];
        $of = static fn (string $type, string $whole, array ...$parts): array => ['transactionId' => 't', 'transactionType' => $type, 'totalAmount' => ['currencyAmount' => $whole], 'breakdowns' => $parts];
        $kinds = static fn (array $movement): array => array_map(static fn (array $one): array => [$one['kind'], $one['amount']], (new AmazonSeller)->shape('payouts', ['@movements' => [$movement]])[0]['@items']);

        self::assertSame([['charge', '100'], ['commission', '-15'], ['tax', '-0.75']], $kinds($of('Shipment', '84.25', $part('Sales', '100'), $part('Expenses', '-15.75', $part('Commission', '-15'), $part('CommissionVAT', '-0.75')))));
        // A part that is missing would make a fee look smaller than it was.
        self::assertSame([['other', '84']], $kinds($of('Shipment', '84', $part('Sales', '100'))));
        self::assertSame([['reserve', '-20']], $kinds($of('Shipment', '-20', $part('CurrentReserveAmount', '-20'))));

        $refund = (new AmazonSeller)->shape('returns', $of('Refund', '-36', $part('Sales', '-42', $part('ProductCharges', '-40'), $part('Tax', '-2')), $part('AmazonFees', '6', $part('Commission', '6'))))[0];
        self::assertSame('42', $refund['@given_back'], 'what the customer got, and not what it cost the seller');
        self::assertArrayNotHasKey('@given_back', (new AmazonSeller)->shape('returns', $of('Refund', '-36', $part('Sales', '-42')))[0]);
    }

    /** What is held back is in no payout, what was let go is there under its new number, and what nothing explains is told. */
    #[Test]
    public function the_parts_of_a_payout_come_to_what_was_paid(): void
    {
        $of = static fn (string $id, string $status, string $amount): array => ['transactionId' => $id, 'transactionType' => 'Shipment', 'transactionStatus' => $status, 'totalAmount' => ['currencyAmount' => $amount, 'currencyCode' => 'AED'], 'breakdowns' => [['breakdownType' => 'Sales', 'breakdownAmount' => ['currencyAmount' => $amount], 'breakdowns' => []]]];
        $parts = static fn (string $state, string $whole): array => array_map(static fn (array $one): array => [$one['key'], $one['kind'], $one['amount']], (new AmazonSeller)->shape('payouts', ['ProcessingStatus' => $state, 'OriginalTotal' => ['CurrencyAmount' => $whole, 'CurrencyCode' => 'AED'], '@movements' => [$of('t-1', 'DEFERRED_RELEASED', '100'), $of('t-2', 'RELEASED', '100'), $of('t-3', 'DEFERRED', '40')]])[0]['@items']);

        self::assertSame([['t-2|0', 'charge', '100']], $parts('Closed', '100'));
        self::assertSame([['t-2|0', 'charge', '100'], ['unexplained', 'not_explained', '-12.5']], $parts('Closed', '87.5'));
        self::assertSame([['t-2|0', 'charge', '100']], $parts('Open', '87.5'), 'an open one is not at its end');

        $payout = static fn (?string $way, string $amount, string $net): array => (new ShopifyPayout)->shape('payouts', ['transactionType' => $way, 'net' => ['amount' => $amount, 'currencyCode' => 'AED'], '@items' => [['net' => ['amount' => $net]]]])[0];
        self::assertSame(['76.40', 1], [$payout('DEPOSIT', '76.40', '76.4')['net']['amount'], count($payout('DEPOSIT', '76.40', '76.4')['@items'])]);
        self::assertSame(['-20.00', '-20.00'], [$payout('WITHDRAWAL', '20.00', '-20')['net']['amount'], $payout('WITHDRAWAL', '-20.00', '-20')['net']['amount']], 'taken from the bank, whichever sign it is told with');
        self::assertNull($payout(null, '20.00', '-20')['net']['amount'], 'without a direction nobody knows');
        self::assertSame(['1.60', 'not_explained'], [($last = array_last($payout('DEPOSIT', '76.40', '74.80')['@items']))['net']['amount'], $last['type']]);
    }

    /** Two pieces of 100 less 20: the store tells a price of 90, which is already less by its share of the 20. */
    #[Test]
    public function the_price_of_a_piece_stands_before_the_reduction_beside_it(): void
    {
        $piece = static fn (array $line): mixed => (new WooCommerceOrder)->shape('orders', ['line_items' => [$line]])[0]['line_items'][0]['@piece'];
        self::assertSame('100', $piece(['subtotal' => '200.00', 'total' => '180.00', 'quantity' => 2, 'price' => 90]));
        self::assertSame('33.333333', $piece(['subtotal' => '100.00', 'quantity' => 3]));
        self::assertNull($piece(['subtotal' => '100.00', 'quantity' => 0]));
    }

    #[Test]
    public function an_order_at_amazon_without_its_payment_waits_and_a_cancelled_one_is_owed_nothing(): void
    {
        $order = static fn (string $state): array => ['fulfillment' => ['fulfillmentStatus' => $state], 'orderItems' => [['product' => ['price' => ['unitPrice' => ['amount' => '4', 'currencyCode' => 'SAR']]]]]];
        self::assertSame([], (new AmazonSeller)->shape('orders', $order('PENDING')));
        self::assertSame(['amount' => '0', 'currencyCode' => 'SAR'], (new AmazonSeller)->shape('orders', $order('CANCELLED'))[0]['proceeds']['grandTotal']);
        self::assertArrayNotHasKey('proceeds', (new AmazonSeller)->shape('orders', $order('SHIPPED'))[0], 'it is told as missing and not taken for nothing');
    }

    #[Test]
    public function an_order_at_noon_is_where_its_pieces_are(): void
    {
        $piece = static fn (string $price, string $at = 'SHIPPED', string $end = 'UNSPECIFIED', string $is = 'CONFIRMED'): array => ['mp_status' => "MP_ITEM_STATUS_{$is}", 'integration_status' => "INTEGRATION_ITEM_STATUS_{$at}", 'delivery_status' => "DELIVERY_STATUS_{$end}", 'delivered_invoice_price' => $price];
        $told = static function (array ...$pieces): array {
            $order = (new NoonOrder)->shape('orders', ['items' => $pieces])[0];

            return [$order['@state'], $order['@total']];
        };

        self::assertSame(['shipped', '9.5'], $told($piece('4.5'), $piece('5')));
        self::assertSame(['processing', '9.5'], $told($piece('4.5'), $piece('5', 'ACKNOWLEDGED')));
        self::assertSame(['delivered', '4.5'], $told($piece('4.5', end: 'DELIVERED'), $piece('5', is: 'CANCELLED')));
        self::assertSame(['cancelled', '0'], $told($piece('4.5', 'OUT_OF_STOCK')));
        self::assertSame(['failed', '4.5'], $told($piece('4.5', end: 'UNDELIVERED')));
        self::assertSame([null, null], $told(), 'an order without a piece in it says nothing');
    }
}
