<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Adapters\Shapes\Amounts;
use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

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

        foreach (is_array($told['line_items'] ?? null) ? $told['line_items'] : [] as $nth => $line) {
            $told['line_items'][$nth] = is_array($line) ? ['@piece' => self::piece($line)] + $line : $line;
        }

        // Without the day of payment in the answer nobody knows.
        return [! array_key_exists('date_paid_gmt', $told) ? $told : ['@paid' => match (true) {
            $state === 'refunded' => 'refunded',
            $state === 'failed' => 'failed',
            ($told['refunds'] ?? []) !== [] => 'partly_refunded',
            default => ($told['date_paid_gmt'] ?? '') !== '' ? 'paid' : 'unpaid',
        }] + $told];
    }

    /**
     * What a piece cost before the reduction that stands beside it. The `price` of the store is already less by it.
     *
     * @param  array<string, mixed>  $line
     */
    private static function piece(array $line): ?string
    {
        try {
            return (string) Amounts::number($line['subtotal'] ?? null)->dividedBy(Amounts::number($line['quantity'] ?? null), 6, RoundingMode::HalfUp)->strippedOfTrailingZeros();
        } catch (MathException) {
            return null;
        }
    }
}
