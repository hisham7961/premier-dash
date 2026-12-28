<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters;

use App\Domain\Connect\Adapters\Shapes\Amounts;
use App\Domain\Connect\Contracts\ShapesARow;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/** noon gives a state and a price to each piece and none to the order. The order is where its pieces are, and costs what those cost that were not taken out. */
final readonly class NoonOrder implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $pieces = is_array($told['items'] ?? null) ? array_filter($told['items'], is_array(...)) : [];
        $left = array_values(array_filter($pieces, static fn (array $one): bool => ($one['mp_status'] ?? null) !== 'MP_ITEM_STATUS_CANCELLED' && ($one['integration_status'] ?? null) !== 'INTEGRATION_ITEM_STATUS_OUT_OF_STOCK'));
        $all = static fn (string $of, string $is): bool => array_all($left, static fn (array $one): bool => ($one[$of] ?? null) === $is);
        $delivered = array_filter(array_column($left, 'delivered_at'));

        $told['@state'] = match (true) {
            $pieces === [] => null,
            $left === [] => 'cancelled',
            $all('delivery_status', 'DELIVERY_STATUS_DELIVERED') => 'delivered',
            $all('delivery_status', 'DELIVERY_STATUS_UNDELIVERED') => 'failed',
            $all('integration_status', 'INTEGRATION_ITEM_STATUS_SHIPPED') => 'shipped',
            array_any($left, static fn (array $one): bool => ($one['integration_status'] ?? null) === 'INTEGRATION_ITEM_STATUS_SHIPPED') => 'processing',
            default => 'confirmed',
        };
        $told['@delivered_at'] = $told['@state'] === 'delivered' && $delivered !== [] ? max($delivered) : null;

        try {
            $told['@total'] = $pieces === [] ? null : (string) array_reduce($left, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus(Amounts::number($one['delivered_invoice_price'] ?? null)), BigDecimal::zero());
        } catch (MathException) {
            $told['@total'] = null;
        }

        return [$told];
    }
}
