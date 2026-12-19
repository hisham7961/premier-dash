<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * LOCAL ONLY. Odoo has no first-class brand; the owner maintains brands here and they are never written back.
 */
class ProductBrand extends Model
{
    use HasFactory;

    protected $table = 'product_brands';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(ProductBrandMapping::class, 'product_brand_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'product_brand_id');
    }
}
