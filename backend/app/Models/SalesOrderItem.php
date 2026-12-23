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
 * Mirror of sale.order.line.
 *
 * Odoo uses display_type to mark section headers and notes, which are rows in the table
 * but not sellable lines. scopeRealLines() excludes them so quantities and totals are right.
 */
class SalesOrderItem extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'product_uom_qty' => 'decimal:6',
            'qty_delivered' => 'decimal:6',
            'qty_invoiced' => 'decimal:6',
            'price_unit' => 'decimal:6',
            'discount' => 'decimal:4',
            'price_subtotal' => 'decimal:6',
            'price_total' => 'decimal:6',
            'price_tax' => 'decimal:6',
            'purchase_price' => 'decimal:6',
            'sequence' => 'integer',
            'is_downpayment' => 'boolean',
            'order_date' => 'datetime',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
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

    public function scopeRealLines(Builder $query): Builder
    {
        return $query->whereNull('display_type');
    }

    /**
     * The SQL predicate for *this line counts as goods*, for every quantity taken off an order.
     *
     * A down payment stands on the order as a line of its own and moved nothing. Its money stays in every
     * value. Where Odoo said nothing the line is counted, for the reason given at
     * {@see InvoiceItem::physicalQuantityPredicate()}, and {@see self::mayBeADownPayment()} says which of
     * those lines leave a doubt behind.
     */
    public static function physicalQuantityPredicate(string $table = 'f'): string
    {
        return sprintf('coalesce(%s.is_downpayment, false) = false', $table);
    }

    /**
     * The SQL predicate for *nobody said whether this line is a down payment, and it could be one*.
     *
     * Up to release 17 Odoo refuses to bill a down payment with anything but a service, and from release 18
     * on the line names no product (`sale/wizard/sale_make_invoice_advance.py`). A line of goods is
     * therefore none, whether Odoo was asked or not. A service, and a product not known here, may be.
     */
    public static function mayBeADownPayment(string $table = 'f', string $product = 'dim_product'): string
    {
        return sprintf("%s.is_downpayment is null and coalesce(%s.product_type, 'service') = 'service'", $table, $product);
    }

    /** The two predicates above, asked of one row that is already here. */
    public function countsAs(?string $productType): string
    {
        return match (true) {
            $this->is_downpayment === true => InvoiceItem::DOWN_PAYMENT,
            $this->is_downpayment === null && ($productType ?? 'service') === 'service' => InvoiceItem::DOWN_PAYMENT_NOT_SAID,
            default => InvoiceItem::GOODS,
        };
    }
}
