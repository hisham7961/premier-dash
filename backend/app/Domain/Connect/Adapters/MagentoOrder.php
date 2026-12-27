<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Adapters\Shapes\Amounts;
use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Magento writes a product with sizes, and a set, as one line for the whole and one for each part of it, both with
 * amounts. Only the line of the whole is kept, or a sale would be counted twice. What was paid follows from the sums:
 * the state of an order says how far it has come, never whether its money is there.
 */
final readonly class MagentoOrder implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $lines = is_array($told['items'] ?? null) ? array_filter($told['items'], is_array(...)) : null;

        if ($lines !== null) {
            $told['items'] = array_values(array_filter($lines, static fn (array $one): bool => $dataset === 'returns' ? isset($one['row_total']) : ($one['parent_item_id'] ?? null) === null));
        }

        if ($dataset === 'orders') {
            $told['@paid'] = self::paid($told);
        }

        return [$told];
    }

    /** @param  array<string, mixed>  $told */
    private static function paid(array $told): string
    {
        try {
            [$whole, $paid, $back] = array_map(static fn (string $of): BigDecimal => Amounts::number($told[$of] ?? 0), ['grand_total', 'total_paid', 'total_refunded']);
        } catch (MathException) {
            return 'unknown';
        }

        return match (true) {
            $back->isPositive() => $back->isLessThan($paid) ? 'partly_refunded' : 'refunded',
            $paid->isZero() => $whole->isZero() ? 'paid' : 'unpaid',
            default => $paid->isLessThan($whole) ? 'partly_paid' : 'paid',
        };
    }
}
