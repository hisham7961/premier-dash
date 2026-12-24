<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\CompanyContext;
use App\Models\InventoryBalance;
use App\Models\InventoryLot;
use App\Models\OdooCapability;
use App\Models\Product;
use App\Models\ProductRecallBatch;
use Brick\Math\BigDecimal;

/**
 * The batches of one product: what they are called, when they run out, and where they are now.
 *
 * Read from the mirror and never written. Where there is nothing to show it says which of three
 * things is true, because an account that does not track batches and a product that has none look
 * the same in an empty table and lead to opposite conclusions in a recall.
 *
 * What a batch passed through on its way is not here. The mirror holds where stock is, not every
 * move of every batch, and `history` says so instead of leaving a reader to assume it.
 */
final class BatchView
{
    public const TRACKED = 'tracked';

    public const NOT_ENABLED = 'batch_tracking_is_not_enabled_for_this_account';

    public const NONE_READ = 'no_batch_has_been_read_from_this_account';

    public const NONE_FOR_THIS_PRODUCT = 'this_product_has_no_batches';

    /** @var list<string> */
    public const STATES = [self::TRACKED, self::NOT_ENABLED, self::NONE_READ, self::NONE_FOR_THIS_PRODUCT];

    /**
     * @return array{
     *     state: string,
     *     batches: list<array<string, mixed>>,
     *     history: array{available: false, reason: string}
     * }
     */
    public static function of(Product $product): array
    {
        $lots = InventoryLot::query()
            ->where('odoo_connection_id', $product->odoo_connection_id)
            ->where('product_id', $product->id)
            ->knownTo(app(CompanyContext::class)->ids())
            ->orderByRaw('expiration_date is null, expiration_date')
            ->orderBy('name')
            ->get();

        return [
            'state' => self::stateOf($product, $lots->isNotEmpty()),
            'batches' => $lots->isEmpty() ? [] : self::rows($product, $lots->all()),
            'history' => ['available' => false, 'reason' => 'the_moves_of_a_batch_are_not_mirrored'],
        ];
    }

    private static function stateOf(Product $product, bool $hasLots): string
    {
        if ($hasLots) {
            return self::TRACKED;
        }

        $capability = OdooCapability::query()
            ->where('odoo_connection_id', $product->odoo_connection_id)
            ->where('model', 'stock.lot')
            ->first();

        if ($capability !== null && (! $capability->available || ! $capability->readable)) {
            return self::NOT_ENABLED;
        }

        return InventoryLot::query()->where('odoo_connection_id', $product->odoo_connection_id)->exists()
            ? self::NONE_FOR_THIS_PRODUCT
            : self::NONE_READ;
    }

    /**
     * @param  list<InventoryLot>  $lots
     * @return list<array<string, mixed>>
     */
    private static function rows(Product $product, array $lots): array
    {
        $ids = array_map(static fn (InventoryLot $lot): int => (int) $lot->id, $lots);

        $balances = InventoryBalance::query()
            ->physical()
            ->where('inventory_balances.odoo_connection_id', $product->odoo_connection_id)
            ->whereIn('inventory_balances.inventory_lot_id', $ids)
            ->leftJoin('inventory_locations', 'inventory_locations.id', '=', 'inventory_balances.inventory_location_id')
            ->orderBy('inventory_locations.complete_name')
            ->get([
                'inventory_balances.inventory_lot_id', 'inventory_balances.quantity',
                'inventory_locations.complete_name as location', 'inventory_locations.name as location_name',
            ])
            ->groupBy('inventory_lot_id');

        $recalled = ProductRecallBatch::query()
            ->whereIn('inventory_lot_id', $ids)
            ->with('recall:id,reference,state')
            ->get()
            ->groupBy('inventory_lot_id');

        return array_map(static function (InventoryLot $lot) use ($balances, $recalled): array {
            $places = $balances->get($lot->id) ?? collect();

            return [
                'id' => (int) $lot->id,
                'name' => $lot->name,
                'expires_on' => $lot->expiration_date?->toDateString(),
                'on_hand' => (string) $places->reduce(
                    static fn (BigDecimal $sum, $row): BigDecimal => $sum->plus((string) $row->quantity),
                    BigDecimal::zero(),
                )->strippedOfTrailingZeros(),
                'places' => $places->map(static fn ($row): array => [
                    'location' => $row->location ?? $row->location_name,
                    'quantity' => (string) BigDecimal::of((string) $row->quantity)->strippedOfTrailingZeros(),
                ])->values()->all(),
                'recalls' => ($recalled->get($lot->id) ?? collect())
                    ->map(static fn (ProductRecallBatch $row): array => [
                        'id' => (int) $row->product_recall_id,
                        'reference' => $row->recall?->reference,
                        'state' => $row->recall?->state,
                    ])->values()->all(),
            ];
        }, $lots);
    }
}
