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
 * Physical stock totals must sum ONLY internal locations, and only leaf locations, or a
 * parent "view" location would double count everything beneath it. scopePhysical() applies
 * both rules; no caller should filter by hand.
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
     * The company's own physical stock: internal usage, leaf locations only.
     */
    public function scopePhysical(Builder $query): Builder
    {
        return $query->where('location_usage', 'internal')
            ->whereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('inventory_locations as loc')
                    ->whereColumn('loc.odoo_id', 'inventory_balances.location_odoo_id')
                    ->whereColumn('loc.odoo_connection_id', 'inventory_balances.odoo_connection_id')
                    ->where('loc.is_leaf', true);
            });
    }
}
