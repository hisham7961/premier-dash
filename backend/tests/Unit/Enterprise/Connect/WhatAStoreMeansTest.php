<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Connect;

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
}
