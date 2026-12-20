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
 * Product-level invoice lines, for document display and product profitability.
 *
 * NOT the ledger. Balance-sheet and P&L figures come from AccountingEntryLine. These two
 * are never summed together — doing so would count every invoice twice.
 */
class InvoiceItem extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'price_unit' => 'decimal:6',
            'discount' => 'decimal:4',
            'price_subtotal' => 'decimal:6',
            'price_total' => 'decimal:6',
            'sign' => 'integer',
            // Null is "the instance did not serve tax_ids"; [] is "Odoo applied no tax to
            // this line". They are different answers and neither is an exemption.
            'tax_odoo_ids' => 'array',
            'invoice_date' => 'date',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(ProductBrand::class, 'product_brand_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->where('move_state', 'posted');
    }

    public function scopeCustomerDocuments(Builder $query): Builder
    {
        return $query->whereIn('move_type', Invoice::CUSTOMER_TYPES);
    }
}
