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
 * Mirror of sale.order.
 *
 * "Eligible" means state in (sale, done): a confirmed commercial commitment. Quotations
 * and cancelled orders are excluded from every KPI unless the user explicitly asks for them.
 */
class SalesOrder extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    /** States that count as a confirmed order. */
    public const ELIGIBLE_STATES = ['sale', 'done'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_order' => 'datetime',
            'commitment_date' => 'datetime',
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
        return $this->hasMany(SalesOrderItem::class);
    }

    public function scopeEligible(Builder $query): Builder
    {
        return $query->whereIn('state', self::ELIGIBLE_STATES);
    }

    public function scopeBetween(Builder $query, \DateTimeInterface $from, \DateTimeInterface $to): Builder
    {
        return $query->whereBetween('date_order', [$from, $to]);
    }

    public function isEligible(): bool
    {
        return in_array($this->state, self::ELIGIBLE_STATES, true);
    }

    public function isCancelled(): bool
    {
        return $this->state === 'cancel';
    }

    public function isQuotation(): bool
    {
        return in_array($this->state, ['draft', 'sent'], true);
    }
}
