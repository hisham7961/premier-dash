<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tax\TaxClassification;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.tax — a rate the business actually has.
 *
 * `amount` is a rate, not money: never converted, never summed, only grouped by. It is cast
 * to string for the same reason every money column in this codebase is — the arithmetic that
 * touches it goes through BigDecimal or does not happen.
 */
class Tax extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'taxes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'string',
            'price_include' => 'boolean',
            'include_base_amount' => 'boolean',
            'active' => 'boolean',
            'sequence' => 'integer',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class, 'tax_group_id');
    }

    /** Taxes charged on what the business sells. */
    public function scopeOnSales(Builder $query): Builder
    {
        return $query->where('type_tax_use', 'sale');
    }

    /**
     * A container tax, whose own amount is meaningless. Its children carry the figures, so
     * summing both would count the same tax twice.
     */
    public function isContainer(): bool
    {
        return $this->classification === TaxClassification::GROUP;
    }
}
