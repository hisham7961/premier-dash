<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Confirmed orders of one company and what each line says about itself.
 *
 * Sales and purchases ask the same three quantities of a line, ordered, moved and invoiced, under
 * different names. Naming them once keeps the two sides of a check from drifting apart.
 */
final readonly class OrderBook
{
    /** Odoo's word for goods, and the one it used for those kept in stock before the two were joined. */
    private const GOODS = ['consu', 'product'];

    /** @param  list<string>  $states */
    private function __construct(
        private CompanyBooks $books,
        private string $orders,
        private string $items,
        private string $orderKey,
        private string $ordered,
        private string $moved,
        private array $states,
        private bool $hasTextLines,
    ) {}

    public static function sales(CompanyBooks $books): self
    {
        return new self($books, 'sales_orders', 'sales_order_items', 'sales_order_id', 'product_uom_qty', 'qty_delivered', SalesOrder::ELIGIBLE_STATES, true);
    }

    public static function purchases(CompanyBooks $books): self
    {
        return new self($books, 'purchase_orders', 'purchase_order_items', 'purchase_order_id', 'product_qty', 'qty_received', PurchaseOrder::ELIGIBLE_STATES, false);
    }

    /** The day an order was confirmed, where the business is. Odoo keeps the moment in another zone. */
    public static function day(): string
    {
        return BusinessTime::localDate('o.date_order');
    }

    public static function dated(): string
    {
        return self::day().' as on_date';
    }

    /** Confirmed orders dated in the period, as `o`. */
    public function confirmed(): Builder
    {
        return $this->books
            ->duringMoment($this->books->table($this->orders, 'o'), 'o.date_order')
            ->whereIn('o.state', $this->states);
    }

    /**
     * The lines of any order, as `l`, each carrying `ordered`, `moved` and `invoiced`.
     *
     * A section title and a note are lines of an order too, and neither is goods.
     */
    public function lines(): Builder
    {
        return $this->books->table($this->items, 'l')
            ->when($this->hasTextLines, static fn (Builder $query): Builder => $query->whereNull('l.display_type'))
            ->selectRaw("l.{$this->orderKey} as order_id, l.product_odoo_id, l.uom_odoo_id, l.price_subtotal, l.price_unit, l.discount")
            ->selectRaw("l.{$this->ordered}::numeric as ordered, l.{$this->moved}::numeric as moved, l.qty_invoiced::numeric as invoiced");
    }

    /**
     * The lines for goods.
     *
     * What was delivered of a service is typed in by hand, where it is recorded at all, and a bundle
     * is delivered by the lines beneath it. Nothing is concluded from the absence of either.
     */
    public function goods(): Builder
    {
        return $this->withProducts()->whereIn('p.product_type', self::GOODS);
    }

    /** The lines whose product is not among those copied, so that nobody can say whether they are goods. */
    public function ofUnknownKind(): Builder
    {
        return $this->withProducts()->whereNull('p.product_type');
    }

    private function withProducts(): Builder
    {
        return $this->lines()->leftJoin('products as p', static fn (JoinClause $join): JoinClause => $join
            ->on('p.odoo_id', '=', 'l.product_odoo_id')
            ->on('p.odoo_connection_id', '=', 'l.odoo_connection_id'));
    }

    /**
     * What some of an order's lines come to, one row per order: how many lines, how much of the
     * goods, and that quantity at the order's own price before tax.
     *
     * Boxes and litres have no sum, so the quantity is null unless the lines share one unit.
     *
     * @param  string  $quantity  an expression over `x.ordered`, `x.moved` and `x.invoiced`
     * @param  string  $condition  which lines
     */
    public function linesWhere(string $quantity, string $condition, ?Builder $lines = null): Builder
    {
        // Multiplied first, divided once and rounded once, to the places the books are kept in. An older
        // Odoo has no discount on a purchase order, and its price is then the price.
        $worth = "case when x.ordered <> 0 then ({$quantity}) * x.price_subtotal::numeric / x.ordered "
            ."else ({$quantity}) * x.price_unit::numeric * (100 - coalesce(x.discount, 0)::numeric) / 100 end";

        return DB::query()->fromSub($lines ?? $this->lines(), 'x')
            ->whereRaw($condition)
            ->groupBy('x.order_id')
            ->selectRaw("x.order_id, count(*) as lines, round(sum({$worth}), 6) as worth")
            ->selectRaw('case when count(*) = 1 or (count(x.uom_odoo_id) = count(*) and count(distinct x.uom_odoo_id) = 1) '
                ."then sum({$quantity}) end as quantity");
    }
}
