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

        $moveIds = $this->idsOf($records, 'move_id');

        if ($moveIds === []) {
            return;
        }

        foreach (DB::table('invoices')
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
            'price_unit' => OdooValue::decimal($record['price_unit'] ?? null),
            'discount' => OdooValue::decimal($record['discount'] ?? null),
            'price_subtotal' => OdooValue::decimal($record['price_subtotal'] ?? null),
            'price_total' => OdooValue::decimal($record['price_total'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null, $invoice['currency']) ?? 'KWD',
            'account_odoo_id' => OdooValue::id($record['account_id'] ?? null),
            'move_type' => $invoice['type'],
            'move_state' => $invoice['state'],
            'invoice_date' => $invoice['date'],
            'sign' => $sign,
        ];
    }

    /**
     * Only product lines of mirrored documents are wanted, so the sync runner narrows the
     * Odoo domain rather than fetching the whole ledger twice.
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
}
