<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mirror of account.move restricted to customer and supplier documents.
 *
 * Revenue is ALWAYS taken from posted documents. Draft invoices are stored (so the owner
 * can see what is pending) but are excluded from every financial figure.
 */
class Invoice extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    public const CUSTOMER_TYPES = ['out_invoice', 'out_refund', 'out_receipt'];

    public const SUPPLIER_TYPES = ['in_invoice', 'in_refund', 'in_receipt'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'date' => 'date',
            'invoice_date_due' => 'date',
            'amount_untaxed' => 'decimal:6',
            'amount_tax' => 'decimal:6',
            'amount_total' => 'decimal:6',
            'amount_residual' => 'decimal:6',
            'amount_untaxed_signed' => 'decimal:6',
            'amount_total_signed' => 'decimal:6',
            'amount_residual_signed' => 'decimal:6',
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
        return $this->hasMany(InvoiceItem::class);
    }

    public function ledgerLines(): HasMany
    {
        return $this->hasMany(AccountingEntryLine::class);
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('state', 'posted');
    }

    public function scopeCustomerDocuments(Builder $query): Builder
    {
        return $query->whereIn('move_type', self::CUSTOMER_TYPES);
    }

    public function scopeSupplierDocuments(Builder $query): Builder
    {
        return $query->whereIn('move_type', self::SUPPLIER_TYPES);
    }

    public function scopeOverdue(Builder $query, ?\DateTimeInterface $asOf = null): Builder
    {
        $asOf ??= now();

        return $query->posted()
            ->whereNotNull('invoice_date_due')
            ->whereDate('invoice_date_due', '<', $asOf)
            ->where('amount_residual', '>', 0);
    }

    public function isCreditNote(): bool
    {
        return in_array($this->move_type, ['out_refund', 'in_refund'], true);
    }

    public function isCustomerDocument(): bool
    {
        return in_array($this->move_type, self::CUSTOMER_TYPES, true);
    }

    /**
     * +1 for an invoice, -1 for a credit note. Used so credit notes subtract from revenue
     * instead of being counted as additional sales.
     */
    public function sign(): int
    {
        return $this->isCreditNote() ? -1 : 1;
    }

    public function daysOverdue(?\DateTimeInterface $asOf = null): ?int
    {
        if ($this->invoice_date_due === null) {
            return null;
        }

        $asOf = $asOf ? CarbonImmutable::parse($asOf) : CarbonImmutable::now();

        return (int) $this->invoice_date_due->startOfDay()->diffInDays($asOf->startOfDay(), false);
    }
}
