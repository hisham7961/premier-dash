<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * WooCommerce has one state for an order and none for its payment: "processing" stands for an order that is paid by card
 * and for one that will be paid at the door. Whether it is paid is told by its day of payment and its refunds, and comes
 * under `@paid`. A cart somebody has open at the checkout is a draft in the same list and no order.
 */
final readonly class WooCommerceOrder implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $state = $told['status'] ?? null;

        if (in_array($state, ['checkout-draft', 'auto-draft'], true)) {
            return [];
        }

        // Without the day of payment in the answer nobody knows.
        return [! array_key_exists('date_paid_gmt', $told) ? $told : ['@paid' => match (true) {
            $state === 'refunded' => 'refunded',
            $state === 'failed' => 'failed',
            ($told['refunds'] ?? []) !== [] => 'partly_refunded',
            default => ($told['date_paid_gmt'] ?? '') !== '' ? 'paid' : 'unpaid',
        }] + $told];
    }
}
