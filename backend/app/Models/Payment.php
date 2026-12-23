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
 * Mirror of account.payment.
 *
 * A payment is cash movement, never revenue. Internal transfers between a company's own
 * accounts are excluded from collections, income and expense by scopeExternal().
 */
class Payment extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    /**
     * Payment states that represent money that actually moved.
     *
     * Which release sends which:
     *
     *  - `posted`     up to 17.0. The payment is in the books.
     *  - `in_process` 18.0 and 19.0, which split "asked for" from "settled".
     *  - `paid`       from 18.0 on.
     *  - `reconciled` from 20.0 on: paid, and matched with the bank or with what it paid. It follows
     *                 `paid`, so without it a payment would leave the collections the day it is matched.
     *
     * That a payment was matched is a boolean of its own on this mirror, whatever the release. See
     * `is_reconciled`.
     *
     * Every reader takes the list from here. A copy of it is one that disagrees the day this moves.
     */
    public const SETTLED_STATES = ['paid', 'posted', 'in_process', 'reconciled'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'amount' => 'decimal:6',
            'amount_company' => 'decimal:6',
            'rate_to_company' => 'decimal:12',
            'is_internal_transfer' => 'boolean',
            'is_reconciled' => 'boolean',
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

    public function scopeSettled(Builder $query): Builder
    {
        return $query->whereIn('state', self::SETTLED_STATES);
    }

    /**
     * Excludes transfers between the company's own accounts.
     *
     * `= false` and not `!= true`, deliberately. Since Odoo 18 removed the field this column
     * was filled from, a payment the connected database never classified is stored as null,
     * and in Postgres `= false` excludes null along with the transfers. So an unclassified
     * payment is counted nowhere rather than counted as a receipt — wrong in the one
     * direction that does not inflate a figure the owner acts on. What it costs is silence,
     * which is why anything that shows a figure built on this scope should say how many rows
     * it could not classify: see scopeTransferStatusUnknown().
     */
    public function scopeExternal(Builder $query): Builder
    {
        return $query->where('is_internal_transfer', false);
    }

    /**
     * The payments Odoo never told us about either way.
     *
     * Not a filter anyone browses by. It exists so that a list or a total which quietly drops
     * these rows can count them and say so, instead of presenting a smaller number as the
     * whole truth.
     */
    public function scopeTransferStatusUnknown(Builder $query): Builder
    {
        return $query->whereNull('is_internal_transfer');
    }

    public function scopeCollections(Builder $query): Builder
    {
        return $query->settled()->external()
            ->where('payment_type', 'inbound')
            ->where('partner_type', 'customer');
    }

    public function scopeSupplierPayments(Builder $query): Builder
    {
        return $query->settled()->external()
            ->where('payment_type', 'outbound')
            ->where('partner_type', 'supplier');
    }
}
