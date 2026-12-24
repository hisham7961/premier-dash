<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rule that assigns products to a brand. Evaluated by ascending priority; first match wins.
 */
class ProductBrandMapping extends Model
{
    use HasFactory;

    protected $table = 'product_brand_mappings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'priority' => 'integer',
        ];
    }

    /** The account a rule on a category is about. The other kinds of rule are about every account. */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(ProductBrand::class, 'product_brand_id');
    }
}
