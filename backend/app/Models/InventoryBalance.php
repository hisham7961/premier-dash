<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of stock.quant — current on-hand quantity per product/location/lot.
 *
 * Physical stock totals sum the locations of `internal` usage and nothing else. A `view`
 * location — the kind that would double count everything beneath it — is excluded by that
 * rule alone, because `view` is named in NON_PHYSICAL_USAGES. scopePhysical() applies it;
 * no caller should filter by hand, and `FactSource::INVENTORY` carries the identical
 * condition for the BI engine with a note pointing here.
 */
class InventoryBalance extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    /** Location usages that are NOT the company's own physical stock. */
    public const NON_PHYSICAL_USAGES = ['supplier', 'customer', 'inventory', 'production', 'transit', 'view'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'reserved_quantity' => 'decimal:6',
            'available_quantity' => 'decimal:6',
            'inventory_quantity' => 'decimal:6',
            'value' => 'decimal:6',
            'inventory_date' => 'datetime',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function companyColumnIsNullable(): bool
    {
        return true;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'inventory_location_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(InventoryLot::class, 'inventory_lot_id');
    }

    /**
     * The company's own physical stock: locations of internal usage.
     *
     * This used to require the location to be a leaf as well, on the stated grounds that a parent
     * view location would otherwise double count its children. It would — but a view location is
     * already excluded by usage, so what the leaf condition actually removed was stock held
     * directly in an internal location that happens to have a child. A standard Odoo warehouse
     * receives into WH/Stock; the first shelf added beneath it makes WH/Stock a non-leaf while it
     * goes on holding every quant it already had, so the condition quietly lost the top of the
     * warehouse. `stock.quant` rows are storage records per product, location and lot, and Odoo
     * does not roll them up — `qty_available` is computed by summing downwards — so adding every
     * internal location counts nothing twice.
     *
     * Reaching into `inventory_locations` had a second cost: it was an EXISTS, so a quant pointing
     * at a location row the mirror had not read yet disappeared from the dashboard rather than
     * being reported. The quant carries the usage it was recorded under, which is all this needs.
     *
     * `StockOnHandDefinitionTest` holds this scope and the BI engine to the same figure.
     */
    public function scopePhysical(Builder $query): Builder
    {
        return $query->where('location_usage', 'internal');
    }
}
