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
 * Mirror of purchase.order.
 *
 * A purchase order is a COMMITMENT, not an expense. It never appears in profit or expense
 * figures — those come from posted accounting entries.
 */
class PurchaseOrder extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    public const ELIGIBLE_STATES = ['purchase', 'done'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_order' => 'datetime',
            'date_approve' => 'datetime',
            'date_planned' => 'datetime',
            'amount_untaxed' => 'decimal:6',
            'amount_tax' => 'decimal:6',
            'amount_total' => 'decimal:6',
            'amount_untaxed_company' => 'decimal:6',
            'amount_total_company' => 'decimal:6',
            'rate_to_company' => 'decimal:12',
            'odoo_create_date' => 'datetime',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function scopeEligible(Builder $query): Builder
    {
        return $query->whereIn('state', self::ELIGIBLE_STATES);
    }
}
