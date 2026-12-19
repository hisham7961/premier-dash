<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of stock.location.
 *
 * is_leaf is computed during sync: a location with no active children. Only leaf internal
 * locations are summed for physical stock, so a parent view location never double counts
 * the quantities held beneath it.
 */
class InventoryLocation extends Model
{
    use CompanyScoped, HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_leaf' => 'boolean',
            'depth' => 'integer',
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

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function scopeInternal(Builder $query): Builder
    {
        return $query->where('usage', 'internal');
    }
}
