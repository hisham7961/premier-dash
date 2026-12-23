<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Intelligence\CustomerKind;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mirror of res.partner — customers and suppliers in one table, as Odoo models them.
 *
 * company_id is NULL for contacts Odoo shares across companies. Such a contact is visible
 * to every company, but its purchases, balances and history are ALWAYS derived from
 * company-scoped transactions, never from this row. That is what stops one company's
 * figures leaking into the other's view of a shared customer.
 */
class Partner extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_company' => 'boolean',
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
            'active' => 'boolean',
            'customer_rank' => 'integer',
            'supplier_rank' => 'integer',
            'odoo_create_date' => 'datetime',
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

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function scopeCustomers(Builder $query): Builder
    {
        return $query->where('is_customer', true);
    }

    public function scopeSuppliers(Builder $query): Builder
    {
        return $query->where('is_supplier', true);
    }

    /**
     * Free-text search across the fields an executive actually looks something up by.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'ilike', $like)
                ->orWhere('display_name', 'ilike', $like)
                ->orWhere('email', 'ilike', $like)
                ->orWhere('phone', 'ilike', $like)
                ->orWhere('mobile', 'ilike', $like)
                ->orWhere('vat', 'ilike', $like);
        });
    }

    /** A contact in its own name, and not a person or an address filed under another one. */
    public function scopeStandingAlone(Builder $query): Builder
    {
        return $query->whereRaw('coalesce(commercial_partner_odoo_id, odoo_id) = odoo_id');
    }

    /** Whether it is a business, or null where the books do not say. */
    public function isABusiness(): ?bool
    {
        return match (CustomerKind::of((bool) $this->is_company, $this->vat, $this->country_code)) {
            CustomerKind::BUSINESS => true,
            CustomerKind::INDIVIDUAL => false,
            default => null,
        };
    }

    /**
     * The identity used to de-duplicate a contact that exists in more than one company.
     * Falls back to the row's own Odoo id when Odoo reports no commercial parent.
     */
    public function identityKey(): string
    {
        return (string) ($this->commercial_partner_odoo_id ?: $this->odoo_id);
    }
}
