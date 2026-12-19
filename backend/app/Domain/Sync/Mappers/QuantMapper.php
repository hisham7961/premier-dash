<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * stock.quant — on-hand quantity per product / location / lot.
 *
 * location_usage is denormalised onto the row so that "physical stock" can be filtered
 * without a join, and so that stock sitting in customer, supplier, transit or virtual
 * locations is excluded from the company's inventory by construction.
 */
final class QuantMapper extends BaseMapper
{
    /** @var array<int, array{id:int, usage:string, warehouse:?int}> */
    private array $locations = [];

    public function model(): string
    {
        return 'stock.quant';
    }

    public function table(): string
    {
        return 'inventory_balances';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('products', $this->idsOf($records, 'product_id'));
        $resolver->preload('inventory_lots', $this->idsOf($records, 'lot_id'));

        $locationIds = $this->idsOf($records, 'location_id');

        if ($locationIds === []) {
            return;
        }

        foreach (DB::table('inventory_locations')
            ->where('odoo_connection_id', $resolver->connectionId())
            ->whereIn('odoo_id', $locationIds)
            ->get(['id', 'odoo_id', 'usage', 'warehouse_id']) as $row) {
            $this->locations[(int) $row->odoo_id] = [
                'id' => (int) $row->id,
                'usage' => (string) $row->usage,
                'warehouse' => $row->warehouse_id === null ? null : (int) $row->warehouse_id,
            ];
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $productOdooId = OdooValue::id($record['product_id'] ?? null);
        $locationOdooId = OdooValue::id($record['location_id'] ?? null);

        if ($productOdooId === null || $locationOdooId === null) {
            return null;
        }

        $location = $this->locations[$locationOdooId] ?? null;

        $quantity = OdooValue::decimal($record['quantity'] ?? null);
        $reserved = OdooValue::decimal($record['reserved_quantity'] ?? null);

        $available = OdooValue::nullableDecimal($record['available_quantity'] ?? null);

        if ($available === null) {
            try {
                $available = (string) BigDecimal::of($quantity)
                    ->minus(BigDecimal::of($reserved))
                    ->toScale(6, RoundingMode::HalfUp);
            } catch (\Throwable) {
                $available = $quantity;
            }
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null)),
            'product_id' => $resolver->resolve('products', $productOdooId),
            'product_odoo_id' => $productOdooId,
            'inventory_location_id' => $location['id'] ?? null,
            'location_odoo_id' => $locationOdooId,
            'location_usage' => $location['usage'] ?? null,
            'warehouse_id' => $resolver->resolve('warehouses', OdooValue::id($record['warehouse_id'] ?? null))
                ?? ($location['warehouse'] ?? null),
            'inventory_lot_id' => $resolver->resolve('inventory_lots', OdooValue::id($record['lot_id'] ?? null)),
            'lot_odoo_id' => OdooValue::id($record['lot_id'] ?? null),
            'quantity' => $quantity,
            'reserved_quantity' => $reserved,
            'available_quantity' => $available,
            'inventory_quantity' => OdooValue::nullableDecimal($record['inventory_quantity'] ?? null),
            // Valuation is only stored when Odoo actually exposes it to the integration
            // user. Null means the inventory-value KPI reports unavailable, not zero.
            'value' => OdooValue::nullableDecimal($record['value'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
            'inventory_date' => OdooValue::dateTime($record['inventory_date'] ?? null),
        ];
    }
}
