<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * LOCAL ONLY reorder thresholds and replenishment policy. Never written to Odoo.
 *
 * One row is a rule written at one width — a product, a supplier, a brand, a company, or every
 * company the owner holds. The most specific rule that says anything about a field wins that field;
 * `PolicyReader` resolves the chain and `InventoryMetrics` reads the low-stock quantity off it.
 *
 * Every replenishment column is nullable with no default, so a row written before them says nothing
 * about replenishment rather than asserting a policy nobody chose.
 */
class InventoryThreshold extends Model
{
    use HasFactory;

    protected $table = 'inventory_thresholds';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'low_stock_qty' => 'decimal:6',
            'expiry_warning_days' => 'integer',
            'priority' => 'integer',
            'service_level' => 'decimal:4',
            'safety_stock_days' => 'integer',
            'min_coverage_days' => 'integer',
            'max_coverage_days' => 'integer',
            'review_days' => 'integer',
            'lead_time_days' => 'decimal:2',
            'minimum_order_qty' => 'decimal:6',
            'order_multiple' => 'decimal:6',
            'purchase_budget' => 'decimal:6',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'supplier_id');
    }
}
