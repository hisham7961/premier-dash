<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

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
            // Null is no answer, and not a no.
            'is_downpayment' => 'boolean',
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

    /**
     * The `display_type` values that mean "this row is a line of the document".
     *
     * Odoo's own definition, from the domain on `account.move.invoice_line_ids`. Null is in the
     * list because null means **this mirror does not know**: the row predates the column, or the
     * instance is Odoo 15.0 or older where every ordinary line carried a false `display_type`.
     * Excluding null would silently empty every quantity figure in the application.
     *
     * Sections, subsections and notes are in Odoo's domain but never in this table — they carry no
     * product, and the sync asks only for lines that do.
     *
     * @var list<string|null>
     */
    public const COMMERCIAL_LINE_KINDS = [null, 'product'];

    /**
     * Lines a customer would recognise, which is not the same as lines carrying a product.
     *
     * A cost-of-goods-sold posting carries the product and the quantity of the sale it costs, so
     * every figure that counts goods has to ask this question and not that one. Written as a scope
     * so that the answer lives in one place: the rule is Odoo's, it changes between Odoo versions,
     * and a copy of it in each of the queries that needs it is a copy that will be missed.
     *
     * Money is the exception that proves it. A cost entry is two equal and opposite halves, so a
     * monetary total is right with or without this scope — which is exactly why its absence went
     * unnoticed. Apply it there too, so that revenue is correct by construction rather than by
     * two errors cancelling.
     *
     * The two terms are grouped explicitly even though, *here*, they need not be: Laravel wraps the
     * where-clauses a scope adds whenever any of them is an `or`, so a bare `->orWhereNull()` in a
     * scope is safe. That protection belongs to the scope mechanism and not to the rule, and the
     * rule is also used by {@see static::commercialLineCondition()} on a raw query builder, where
     * there is no such wrapping and a bare `or` would compile to `company_id = 7 AND display_type =
     * 'product' OR display_type IS NULL`. `OR` binds last, so that reads every null-typed line of
     * every other company — a cross-company disclosure that shows up as a slightly larger number
     * and never as a wrong one. Both forms are written the same way so that neither depends on
     * remembering which of them is protected.
     */
    public function scopeCommercialLines(Builder $query): Builder
    {
        $column = $query->qualifyColumn('display_type');

        return $query->where(static fn (Builder $group): Builder => $group
            ->whereIn($column, self::namedCommercialKinds())
            ->orWhereNull($column));
    }

    /**
     * The same rule for a raw query builder, which is how the analytics engine reads this table.
     *
     * `$column` is qualified by the caller because the aggregates alias this table — `f`, `line`,
     * `invoice_items` — and an unqualified `display_type` is ambiguous the moment a join brings in
     * another table that has one.
     */
    public static function commercialLineCondition(QueryBuilder $query, string $column): QueryBuilder
    {
        return $query->where(static fn (QueryBuilder $group): QueryBuilder => $group
            ->whereIn($column, self::namedCommercialKinds())
            ->orWhereNull($column));
    }

    /**
     * The SQL predicate for *this line counts as a physical unit*.
     *
     * One definition, used inside every quantity measure's own `SUM(...) FILTER (WHERE ...)`, so
     * that none of them spells it twice and none of them forgets.
     *
     * **A down payment is excluded here and nowhere else.** Odoo writes one as an ordinary
     * `display_type = 'product'` line carrying a down-payment service product at quantity 1, and
     * writes the deduction that cancels it on the final invoice the same way. The pair belongs to
     * the document and to its revenue: dropping either half would make the invoice total wrong,
     * which is a worse error than the one being corrected. So the row stays, every money measure
     * keeps reading it, and only the quantity measures leave it out — because one unit of a
     * down-payment product is not one unit of anything shipped.
     *
     * `null` means the instance said nothing about this line, and is counted. That is the same
     * judgement `display_type`'s null gets and for the same reason: treating silence as a down
     * payment would drop ordinary sales from every quantity on an Odoo too old to answer, which is
     * the larger error in the opposite direction. How many such rows there are is reported by the
     * Data Quality Center rather than left for the owner to infer.
     */
    public static function physicalQuantityPredicate(string $table = 'f'): string
    {
        return sprintf('coalesce(%s.is_downpayment, false) = false', $table);
    }

    /** What a line of a document counts as in a quantity, for a page that shows the line itself. */
    public const GOODS = 'goods';

    public const DOWN_PAYMENT = 'down_payment';

    public const KIND_NOT_SAID = 'kind_not_said';

    public const DOWN_PAYMENT_NOT_SAID = 'down_payment_not_said';

    /** The two predicates above, asked of one row that is already here. */
    public function countsAs(): string
    {
        return match (true) {
            $this->is_downpayment === true => self::DOWN_PAYMENT,
            $this->display_type === null => self::KIND_NOT_SAID,
            $this->is_downpayment === null => self::DOWN_PAYMENT_NOT_SAID,
            default => self::GOODS,
        };
    }

    /**
     * {@see self::COMMERCIAL_LINE_KINDS} without the null, which `whereIn` cannot express.
     *
     * @return list<string>
     */
    private static function namedCommercialKinds(): array
    {
        return array_values(array_filter(
            self::COMMERCIAL_LINE_KINDS,
            static fn (?string $kind): bool => $kind !== null,
        ));
    }
}
