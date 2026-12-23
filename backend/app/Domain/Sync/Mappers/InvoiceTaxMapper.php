<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Invoice;
use App\Models\OdooConnection;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Facades\DB;

/**
 * The tax lines Odoo posted — the accounting record of what was charged.
 *
 * This is the third pass over `account.move.line`. The ledger pass takes every line, the
 * product pass takes the lines carrying a product, and this one takes the lines Odoo created
 * *as* a tax (`tax_line_id` set). The three domains are disjoint, so nothing is counted
 * twice.
 *
 * Why not subtract the subtotal from the total instead? Because that answer is usually right
 * and occasionally wrong, and there is no way to tell which from the result: Odoo rounds per
 * line or per document depending on the company's setting, a line can carry several taxes, a
 * tax can affect the base of the next, and a repartition line can be negative. Odoo already
 * resolved all of that when it posted these lines. Copying them is the only way the figure
 * here equals the figure on the invoice the customer received.
 *
 * ## Orientation
 *
 * Odoo writes a tax line as a debit or a credit depending on which side of the business the
 * document sits, and flips the whole document again for a credit note. Two flips cancel, so
 * a refund's tax reads positive in Odoo exactly as an invoice's does — which is right for an
 * invoice PDF and useless for arithmetic.
 *
 * So the stored amounts are turned to one orientation: **positive is tax charged on this
 * document**, with `sign` carrying the credit-note direction separately, exactly as
 * `invoice_items` does for revenue. A negative repartition factor — a reverse charge, where
 * one posted line adds the tax and another takes it away — survives as a negative amount
 * rather than being flattened by an absolute value.
 *
 * ## Parts of one tax
 *
 * A tax that is shared out between accounts, or that the buyer owes and recovers, is posted in several
 * parts, and each names the whole base. Which part a line is comes with it, so that the base is added up
 * from one of them: see `App\Domain\Intelligence\TaxBase`.
 */
final class InvoiceTaxMapper extends BaseMapper
{
    /** @var array<int, array{id:int, type:string, state:string, date:?string, currency:?string, company:int, company_currency:?string}> */
    private array $invoices = [];

    public function model(): string
    {
        return 'account.move.line';
    }

    public function table(): string
    {
        return 'invoice_taxes';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('taxes', $this->idsOf($records, 'tax_line_id'));
        $resolver->preload('tax_groups', $this->idsOf($records, 'tax_group_id'));

        $moveIds = $this->idsOf($records, 'move_id');

        if ($moveIds === []) {
            return;
        }

        foreach (DB::table('invoices')
            ->where('odoo_connection_id', $resolver->connectionId())
            ->whereIn('odoo_id', $moveIds)
            ->get(['id', 'odoo_id', 'move_type', 'state', 'invoice_date', 'currency_code', 'company_id', 'company_currency_code']) as $row) {
            $this->invoices[(int) $row->odoo_id] = [
                'id' => (int) $row->id,
                'type' => (string) $row->move_type,
                'state' => (string) $row->state,
                'date' => $row->invoice_date,
                'currency' => $row->currency_code,
                'company' => (int) $row->company_id,
                'company_currency' => $row->company_currency_code,
            ];
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $moveOdooId = OdooValue::id($record['move_id'] ?? null);
        $invoice = $moveOdooId !== null ? ($this->invoices[$moveOdooId] ?? null) : null;

        // A tax line of a journal entry the mirror does not keep as a document.
        if ($invoice === null) {
            return null;
        }

        $taxOdooId = OdooValue::id($record['tax_line_id'] ?? null);

        // Not a tax line. The runner's domain already excludes these; this is the guard for
        // a fixture or an instance that ignores it.
        if ($taxOdooId === null) {
            return null;
        }

        $sign = in_array($invoice['type'], ['out_refund', 'in_refund'], true) ? -1 : 1;
        $orient = self::orientation($invoice['type']) * $sign;
        $groupOdooId = OdooValue::id($record['tax_group_id'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'invoice_id' => $invoice['id'],
            'move_odoo_id' => $moveOdooId,
            'company_id' => $invoice['company'],
            'tax_id' => $resolver->resolve('taxes', $taxOdooId),
            'tax_odoo_id' => $taxOdooId,
            'tax_part_odoo_id' => OdooValue::id($record['tax_repartition_line_id'] ?? null),
            'tax_group_id' => $resolver->resolve('tax_groups', $groupOdooId),
            'tax_group_odoo_id' => $groupOdooId,
            'name' => OdooValue::string($record['name'] ?? null),
            'base_amount_company' => self::oriented($record['tax_base_amount'] ?? null, self::baseIsTurnedAlready($record) ? 1 : $orient),
            'tax_amount_company' => self::oriented($record['balance'] ?? null, $orient),
            'tax_amount' => self::oriented($record['amount_currency'] ?? null, $orient),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null, $invoice['currency']) ?? 'KWD',
            'company_currency_code' => $invoice['company_currency'],
            'move_type' => $invoice['type'],
            'move_state' => $invoice['state'],
            'invoice_date' => $invoice['date'],
            'sign' => $sign,
        ];
    }

    /**
     * Whether this Odoo writes a base the way the document reads.
     *
     * Up to Odoo 18 it does, on a sale, a purchase and what gives either back. From Odoo 19 on a base is
     * signed as the line that carries it, so that of a sale is a credit. The older ones are told by a field
     * of a posted line that no later one has.
     *
     * @param  array<string, mixed>  $record
     */
    private static function baseIsTurnedAlready(array $record): bool
    {
        return array_key_exists('tax_tag_invert', $record) || array_key_exists('exclude_from_invoice_tab', $record);
    }

    /**
     * Turn one posted amount to the document's own orientation, exactly.
     *
     * The amounts arrive as strings and stay strings: this is money, and PHP's float is not
     * allowed near it anywhere in this codebase. Negating through BigDecimal also spares the
     * mirror a row reading `-0.000`.
     */
    private static function oriented(mixed $value, int $orient): string
    {
        $amount = OdooValue::decimal($value);

        if ($orient === 1) {
            return $amount;
        }

        try {
            return (string) BigDecimal::of($amount)->negated();
        } catch (MathException) {
            return '0';
        }
    }

    /**
     * Which way round Odoo posts an increase on this kind of document: a sale's tax is a
     * credit, a purchase's a debit.
     */
    private static function orientation(string $moveType): int
    {
        return in_array($moveType, Invoice::CUSTOMER_TYPES, true) ? -1 : 1;
    }

    /**
     * Tax lines of mirrored documents only, so the runner narrows the Odoo domain rather
     * than reading the whole ledger a third time.
     *
     * Read by `MapperRegistry`'s `invoice_taxes` step, which restated the first clause and
     * dropped the second until TAX-12.
     *
     * @return list<mixed>
     */
    public static function domain(): array
    {
        return [
            ['tax_line_id', '!=', false],
            ['move_id.move_type', 'in', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES]],
        ];
    }
}
