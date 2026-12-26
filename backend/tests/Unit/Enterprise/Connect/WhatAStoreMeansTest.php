<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Connect;

use App\Domain\Connect\Adapters\AmazonSeller;
use App\Domain\Connect\Adapters\NoonOrder;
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
