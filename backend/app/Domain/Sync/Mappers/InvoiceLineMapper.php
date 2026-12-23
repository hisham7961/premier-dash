<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Invoice;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

/**
 * Product lines of customer and supplier documents, read from account.move.line.
 *
 * Only lines that carry a product, belong to a document move, **and that Odoo itself counts as
 * lines of that document** are kept. The receivable, payable and tax lines of the same move are
 * the ledger's business, not this table's. Summing invoice_items and accounting_entry_lines
 * together would count every invoice twice.
 *
 * ## Carrying a product is not evidence of being a sale
 *
 * That was the rule here until it was found to be wrong, and it is worth saying why, because the
 * reasoning is not obvious and the failure was silent for a long time.
 *
 * Where stock is valued at the point of invoicing, Odoo posts the cost of the sale onto the
 * invoice move itself: a debit to the expense account and a credit to stock valuation, both
 * carrying `display_type = 'cogs'`. Odoo copies the revenue line's `product_id` **and its
 * `quantity`** onto both halves, because it must record what was costed. Both therefore satisfied
 * `product_id != false` and were mirrored here as though the goods had been sold three times.
 *
 * The money stayed right. The two halves are equal and opposite, so they disappear from any sum of
 * `price_subtotal` — which is why every monetary test in this suite passed, and why the Data
 * Quality Center's own invoice check, which compares line money against the invoice total, passed
 * too. **Quantity is the one column where a cancelling pair does not cancel**, because both halves
 * carry a positive quantity. `SUM(quantity)` returned a whole multiple of the truth: a plausible
 * figure, in the right units, with nothing about it that looks like an error.
 *
 * In Odoo 17 and 18 this needed the company's anglo-saxon flag. **In 19.0 that gate is gone** —
 * `stock_account` now emits the pair for any storable product with perpetual valuation, flag or
 * no flag — so it is the ordinary case on the version this platform targets, not a corner of it.
 *
 * `tests/Feature/Sync/CommercialInvoiceLinesTest.php` holds all of this from synthetic data.
 */
final class InvoiceLineMapper extends BaseMapper
{
    /** @var array<int, array{id:int, type:string, state:string, date:?string, currency:?string, company:int}> */
    private array $invoices = [];

    public function model(): string
    {
        return 'account.move.line';
    }

    public function table(): string
    {
        return 'invoice_items';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('products', $this->idsOf($records, 'product_id'));
        $resolver->preload('units_of_measure', array_values(array_filter(array_map(
            static fn (array $record): ?int => self::unitOf($record),
            $records,
        ))));

        $moveIds = $this->idsOf($records, 'move_id');

        if ($moveIds === []) {
            return;
        }

        foreach (DB::table('invoices')
            ->where('odoo_connection_id', $resolver->connectionId())
            ->whereIn('odoo_id', $moveIds)
            ->get(['id', 'odoo_id', 'move_type', 'state', 'invoice_date', 'currency_code', 'company_id']) as $row) {
            $this->invoices[(int) $row->odoo_id] = [
                'id' => (int) $row->id,
                'type' => (string) $row->move_type,
                'state' => (string) $row->state,
                'date' => $row->invoice_date,
                'currency' => $row->currency_code,
                'company' => (int) $row->company_id,
            ];
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $moveOdooId = OdooValue::id($record['move_id'] ?? null);
        $invoice = $moveOdooId !== null ? ($this->invoices[$moveOdooId] ?? null) : null;

        // Not part of a mirrored document (it's a journal entry line) — skip.
        if ($invoice === null) {
            return null;
        }

        $productOdooId = OdooValue::id($record['product_id'] ?? null);

        // Receivable / payable / tax lines carry no product. They belong to the ledger only.
        if ($productOdooId === null) {
            return null;
        }

        // Up to 15.0 the answer is a field of its own, and `product` is the word for its "yes" since.
        $displayType = OdooValue::string($record['display_type'] ?? null) ?? match (OdooValue::nullableBool($record['exclude_from_invoice_tab'] ?? null)) {
            true => 'cogs',
            false => 'product',
            null => null,
        };

        if (! self::isCommercialLine($displayType)) {
            return null;
        }

        // Odoo stores a credit note's amounts positive and distinguishes it by move_type.
        // The sign column makes that explicit for every downstream aggregate.
        $sign = in_array($invoice['type'], ['out_refund', 'in_refund'], true) ? -1 : 1;

        return [
            ...$this->envelope($record, $connection),
            'invoice_id' => $invoice['id'],
            'move_odoo_id' => $moveOdooId,
            'company_id' => $invoice['company'],
            'product_id' => $resolver->resolve('products', $productOdooId),
            'product_odoo_id' => $productOdooId,
            // The brand is no answer of Odoo's: `PostSyncPasses::brandsOntoLines()` keeps it, and a second reading leaves it.
            'name' => OdooValue::string($record['name'] ?? null),
            // Odoo's own word for what this line is. Null means the instance said nothing — not
            // "ordinary line" — and every reader treats null as commercial, which is what it was
            // before the column existed.
            'display_type' => $displayType,
            // Whether Odoo calls this line a down payment. **Null is a third answer** and means
            // this instance said nothing — the field is requested as optional, so a database that
            // does not carry it is never asked and the key simply does not arrive. Storing `false`
            // for that silence would claim the line is an ordinary sale when nobody said so, and
            // the quantity measures read the difference.
            //
            // Where the line does not answer, this mirror does not go looking: a deposit can also
            // be identified through the sale order that raised it, and that is a join across two
            // models this mapper does not hold. The honest consequence is that such rows carry no
            // answer at all, which `DownPaymentInvoiceLines` in the Data Quality Center reports as
            // an unknown rather than leaving the owner to infer it.
            //
            // The line is kept either way. A down payment and the deduction that cancels it on the
            // final invoice are a pair, both belong to the document's revenue, and dropping either
            // half would make the invoice total wrong. What reads it is the **quantity** measures,
            // which leave it out, because one unit of a down-payment service product is not one
            // unit of anything shipped.
            'is_downpayment' => OdooValue::nullableBool($record['is_downpayment'] ?? null),
            'quantity' => OdooValue::decimal($record['quantity'] ?? $record['product_uom_qty'] ?? null),
            // The unit this line was written in. Odoo keeps it on the line, not only on the
            // product, so the same product can be sold in Units on one line and Dozens on the
            // next; a quantity metric reads this to decide whether it is adding comparable
            // things. Null when Odoo did not expose the field, which reads as "unknown unit".
            'uom_id' => $resolver->resolve('units_of_measure', self::unitOf($record)),
            'uom_odoo_id' => self::unitOf($record),
            'price_unit' => OdooValue::decimal($record['price_unit'] ?? null),
            'discount' => OdooValue::decimal($record['discount'] ?? null),
            'price_subtotal' => OdooValue::decimal($record['price_subtotal'] ?? null),
            'price_total' => OdooValue::decimal($record['price_total'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null, $invoice['currency']) ?? 'KWD',
            'account_odoo_id' => OdooValue::id($record['account_id'] ?? null),
            'tax_odoo_ids' => self::taxIds($record),
            'move_type' => $invoice['type'],
            'move_state' => $invoice['state'],
            'invoice_date' => $invoice['date'],
            'sign' => $sign,
        ];
    }

    /**
     * Odoo's own answer to "is this a line of the document", not ours.
     *
     * `account.move.invoice_line_ids` is a domain-restricted subset of `line_ids`, and the domain
     * is the definition — 19.0, `addons/account/models/account_move.py`:
     *
     *     domain=[('display_type', 'in', ('product', 'line_section', 'line_subsection', 'line_note'))]
     *
     * Of those four, only `product` carries amounts; sections, subsections and notes are headings
     * and have neither a product nor a quantity, so they never reach this method — the Odoo domain
     * already requires `product_id != false`. The check is written against the whole vocabulary
     * anyway, because a mapper that relies on an earlier filter to make it correct is one edit away
     * from not being.
     *
     * **Null is kept, and that is the careful part.** `display_type` is `required=True` from Odoo
     * 16.0, so a null here means one of two things: the line was mirrored before this column
     * existed, or the instance is 15.0 or older, where the field was a UX marker that was false on
     * every ordinary line. Treating null as "not commercial" would empty this table on such an
     * instance and on every row already mirrored — a silent catastrophe dressed as a bug fix.
     *
     * Those releases tell a cost line from a sale by `exclude_from_invoice_tab`, which is how they
     * define the lines of an invoice themselves. It is asked for there: {@see self::askedUpTo15()}.
     *
     * One kind deliberately NOT excluded: a sale-order **down payment** is an ordinary
     * `display_type = 'product'` line carrying the down-payment product at quantity 1, and so is
     * the deduction line on the final invoice. They belong to the document and to its revenue, and
     * dropping one half of that pair would make the invoice total wrong. So the row is kept and
     * `is_downpayment` is stored beside it, and the **quantity** measures are the only readers that
     * leave it out — see `InvoiceItem::physicalQuantityPredicate()`.
     */
    private static function isCommercialLine(?string $displayType): bool
    {
        if ($displayType === null || $displayType === '') {
            return true;
        }

        return $displayType === 'product';
    }

    /**
     * Which taxes Odoo applied to this line, as a JSON array of Odoo ids.
     *
     * Null and `[]` are different answers and are kept apart: null means the instance did
     * not serve `tax_ids`, `[]` means Odoo applied no tax to this line. Neither is a
     * zero-rated supply, and a report that treats them as one would invent an exemption.
     *
     * How much each of those taxes came to is not here — a line's tax is apportioned by
     * Odoo's own engine, and `invoice_taxes` carries what it posted.
     *
     * The sync runner writes through the query builder, which has no model casts, so the
     * value is encoded here rather than handed over as a PHP array.
     *
     * @param  array<string, mixed>  $record
     */
    private static function taxIds(array $record): ?string
    {
        if (! array_key_exists('tax_ids', $record)) {
            return null;
        }

        $ids = $record['tax_ids'];

        if (! is_array($ids)) {
            // Odoo sends `false` for an unset to-many on some transports.
            return $ids === false ? '[]' : null;
        }

        $clean = [];

        foreach ($ids as $id) {
            if (is_int($id) && $id > 0) {
                $clean[] = $id;
            } elseif (is_string($id) && ctype_digit($id)) {
                $clean[] = (int) $id;
            }
        }

        sort($clean);

        return json_encode(array_values(array_unique($clean))) ?: null;
    }

    /**
     * Only product lines of mirrored documents are wanted, so the sync runner narrows the
     * Odoo domain rather than fetching the whole ledger twice.
     *
     * Read by `MapperRegistry`'s `invoice_items` step, which restated the first clause and
     * dropped the second until TAX-12. `map()` skips a line whose move is not mirrored, so the
     * narrowing is about what is *asked for*, not about what is stored.
     *
     * @return list<mixed>
     */
    public static function domain(): array
    {
        return [
            ['product_id', '!=', false],
            ['move_id.move_type', 'in', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES]],
            /*
             * The same rule as {@see self::isCommercialLine()}, asked of Odoo rather than applied
             * here, and it has to be in both places for two separate reasons.
             *
             * **It is what retires the rows already mirrored.** `SyncRunner::markRemoved()` marks
             * every held row whose id did not come back from a complete pass, and it reads the pass
             * through this domain. Narrowing only the PHP filter would leave the cost lines
             * mirrored before this change sitting in the table forever, counted by everything,
             * because a filtered-out record is never upserted and so never corrected. Narrowing the
             * domain makes the next full sync mark them `removed_at`, which every reader already
             * honours — reversible, audited in `sync_jobs.records_removed`, and nothing deleted.
             *
             * **It is what keeps the completeness check honest.** `CompletenessVerifier` compares
             * the rows held against Odoo's `search_count` over this domain. Narrow one side only
             * and the admin sync page reports the step permanently short, which is a true statement
             * about two questions that are no longer the same question.
             *
             * `false` is in the list beside `'product'` so that one domain serves every version.
             * `display_type` is `required=True` from Odoo 16.0 and holds `'product'` on an ordinary
             * line; through 15.0 it was a UX marker left false on everything but sections and
             * notes. Each value matches on exactly the versions where it is the right one, and the
             * field itself has existed throughout, so this cannot ask for a column Odoo lacks.
             */
            ['display_type', 'in', ['product', false]],
        ];
    }

    /**
     * What is asked besides, of a release that marks a cost line by a field of its own.
     *
     * In both places for the reasons {@see self::domain()} gives, and by a clause of its own: `false`
     * is what an ordinary line says there, and what a cost line says too.
     *
     * @return list<mixed>
     */
    public static function askedUpTo15(): array
    {
        return [['exclude_from_invoice_tab', '=', false]];
    }

    /**
     * The Odoo id of the unit this line was written in, or null where this Odoo names none.
     *
     * It is `product_uom_id` in every release that was read.
     *
     * @param  array<string, mixed>  $record
     */
    private static function unitOf(array $record): ?int
    {
        return OdooValue::id($record['product_uom_id'] ?? null) ?? OdooValue::id($record['product_uom'] ?? null);
    }
}
