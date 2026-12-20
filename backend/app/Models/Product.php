<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mirror of product.product.
 *
 * standard_price is company-dependent in Odoo and is read in the correct company context.
 * It is the CURRENT cost — it is never presented as the historical cost of a past sale
 * without the surrounding figure being labelled an estimate.
 */
class Product extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_storable' => 'boolean',
            'brand_locked' => 'boolean',
            'list_price' => 'decimal:6',
            'standard_price' => 'decimal:6',
            'variant_attributes' => 'array',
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

    public function brand(): BelongsTo
    {
        return $this->belongsTo(ProductBrand::class, 'product_brand_id');
    }

    /**
     * The category this product belongs to, within this product's own Odoo account.
     *
     * An Odoo id names a category only inside one database, so the connection is part of the
     * relation and not a detail of the caller: without the second predicate this returns whichever
     * account's category happened to carry the same number. It has no caller today, which is the
     * only reason it never produced a wrong screen.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_odoo_id', 'odoo_id')
            ->where('product_categories.odoo_connection_id', $this->odoo_connection_id);
    }

    public function salesOrderItems(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function inventoryBalances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like, $term) {
            $q->where('name', 'ilike', $like)
                ->orWhere('default_code', 'ilike', $like)
                ->orWhere('barcode', '=', $term);
        });
    }

    public function sku(): ?string
    {
        return $this->default_code;
    }
}
