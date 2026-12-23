<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

/**
 * stock.move.
 *
 * is_return marks a PHYSICAL return — goods moving from a customer location back into an
 * internal one. It is tracked entirely separately from credit notes, because a credit note
 * may be a price correction with no goods returned, and goods may come back without one.
 */
final class StockMoveMapper extends BaseMapper
{
    /** @var array<int, string> */
    private array $locationUsage = [];

    public function model(): string
    {
        return 'stock.move';
    }

    public function table(): string
    {
        return 'inventory_movements';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('products', $this->idsOf($records, 'product_id'));
        $resolver->preload('units_of_measure', array_values(array_filter(array_map(
            static fn (array $record): ?int => self::unitOf($record),
            $records,
        ))));
        $resolver->preload('shipments', $this->idsOf($records, 'picking_id'));

        $locationIds = array_values(array_unique([
            ...$this->idsOf($records, 'location_id'),
            ...$this->idsOf($records, 'location_dest_id'),
        ]));

        if ($locationIds === []) {
            return;
        }

        foreach (DB::table('inventory_locations')
            ->where('odoo_connection_id', $resolver->connectionId())
            ->whereIn('odoo_id', $locationIds)
            ->get(['odoo_id', 'usage']) as $row) {
            $this->locationUsage[(int) $row->odoo_id] = (string) $row->usage;
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $date = OdooValue::dateTime($record['date'] ?? null);
        $productOdooId = OdooValue::id($record['product_id'] ?? null);

        if ($companyId === null || $date === null || $productOdooId === null) {
            return null;
        }

        $fromId = OdooValue::id($record['location_id'] ?? null);
        $toId = OdooValue::id($record['location_dest_id'] ?? null);
        $fromUsage = $fromId !== null ? ($this->locationUsage[$fromId] ?? null) : null;
        $toUsage = $toId !== null ? ($this->locationUsage[$toId] ?? null) : null;

        $isReturn = $fromUsage === 'customer'
            && $toUsage === 'internal'
            && OdooValue::id($record['origin_returned_move_id'] ?? null) !== null;

        // Odoo marks a return by origin_returned_move_id; where that field is unavailable
        // the direction alone is used, which is the best signal the database offers.
        if (! $isReturn && $fromUsage === 'customer' && $toUsage === 'internal') {
            $isReturn = true;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'reference' => OdooValue::string($record['reference'] ?? null),
            'product_id' => $resolver->resolve('products', $productOdooId),
            'product_odoo_id' => $productOdooId,
            'date' => $date,
            'state' => OdooValue::string($record['state'] ?? null, 'draft'),
            // `quantity_done` up to 16.0. Null where this Odoo has neither: that nothing is known about
            // what was moved is not that nothing was moved.
            'quantity' => OdooValue::nullableDecimal($record['quantity'] ?? $record['quantity_done'] ?? null),
            'product_uom_qty' => OdooValue::decimal($record['product_uom_qty'] ?? null),
            // The unit this line was written in. Odoo keeps it on the line, not only on the
            // product, so the same product can be sold in Units on one line and Dozens on the
            // next; a quantity metric reads this to decide whether it is adding comparable
            // things. Null when Odoo did not expose the field, which reads as "unknown unit".
            'uom_id' => $resolver->resolve('units_of_measure', self::unitOf($record)),
            'uom_odoo_id' => self::unitOf($record),
            'location_odoo_id' => $fromId,
            'location_usage' => $fromUsage,
            'location_dest_odoo_id' => $toId,
            'location_dest_usage' => $toUsage,
            'shipment_id' => $resolver->resolve('shipments', OdooValue::id($record['picking_id'] ?? null)),
            'picking_odoo_id' => OdooValue::id($record['picking_id'] ?? null),
            'origin' => OdooValue::string($record['origin'] ?? null),
            'is_return' => $isReturn,
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
        ];
    }

    /**
     * The Odoo id of the unit this movement was written in, or null where this Odoo names none.
     *
     * `product_uom` up to 19.0 and `uom_id` from 20.0. Whichever came back is read.
     *
     * @param  array<string, mixed>  $record
     */
    private static function unitOf(array $record): ?int
    {
        return OdooValue::id($record['uom_id'] ?? null)
            ?? OdooValue::id($record['product_uom'] ?? null)
            ?? OdooValue::id($record['product_uom_id'] ?? null);
    }
}
