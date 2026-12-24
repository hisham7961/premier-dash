<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of purchase.order.line.
 */
class PurchaseOrderItem extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'purchase_order_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'product_qty' => 'decimal:6',
            'qty_received' => 'decimal:6',
            'qty_invoiced' => 'decimal:6',
            'price_unit' => 'decimal:6',
            'discount' => 'decimal:4',
            'price_subtotal' => 'decimal:6',
            'price_total' => 'decimal:6',
            'price_tax' => 'decimal:6',
            'date_planned' => 'datetime',
            'order_date' => 'datetime',
            'odoo_write_date' => 'datetime',
            'odoo_create_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * The lines that are for something: not a heading, and not a note.
     *
     * Odoo says which they are, and on a line read before it was asked it has not. What both have in
     * common is that they name no product, no quantity and no price, and a line of an order that
     * names none of the three orders nothing.
     */
    public static function orderedPredicate(string $alias = 'purchase_order_items'): string
    {
        return "({$alias}.display_type is null and not ({$alias}.product_odoo_id is null and {$alias}.product_qty = 0 and {$alias}.price_unit = 0))";
    }

    public function isNote(): bool
    {
        return $this->display_type !== null
            || ($this->product_odoo_id === null && BigDecimal::of((string) $this->product_qty)->isZero() && BigDecimal::of((string) $this->price_unit)->isZero());
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
