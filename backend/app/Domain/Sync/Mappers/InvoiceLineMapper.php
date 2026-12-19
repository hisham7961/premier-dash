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
 * Only lines that carry a product and belong to a document move are kept; the receivable,
 * payable and tax lines of the same move are the ledger's business, not this table's.
 * Summing invoice_items and accounting_entry_lines together would count every invoice twice.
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

        $displayType = OdooValue::string($record['display_type'] ?? null);

        if (in_array($displayType, ['line_section', 'line_note'], true)) {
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
            'product_brand_id' => null, // assigned by the brand-mapping pass
            'name' => OdooValue::string($record['name'] ?? null),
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
        ];
    }

    /**
     * The Odoo id of the unit this line was written in.
     *
     * Odoo 18 renamed `product_uom` to `product_uom_id`; both are requested and whichever came
     * back is read, so one mirror serves both versions and a database that exposes neither
     * leaves the unit unknown rather than assumed.
     *
     * @param  array<string, mixed>  $record
     */
    private static function unitOf(array $record): ?int
    {
        return OdooValue::id($record['product_uom_id'] ?? null) ?? OdooValue::id($record['product_uom'] ?? null);
    }
}
