<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\Permissions;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\User;

/**
 * The documents a document is actually linked to.
 *
 * V3 §22 asks an order's page for its shipments, §23 asks an invoice's page for its credit notes,
 * and both say the links must be real: §22 forbids inventing an order-to-payment relationship from
 * a matching customer and amount, §23 asks for related documents "where verified". So this class
 * answers only from columns Odoo itself filled in with another record's id:
 *
 *   `shipments.sale_order_odoo_id`       the order a transfer was raised from
 *   `shipments.purchase_order_odoo_id`   the purchase order a receipt was raised from
 *   `invoices.reversed_entry_odoo_id`    the document a credit note reverses
 *
 * `invoices.invoice_origin` is deliberately not read here. It is text — Odoo writes the source
 * document's *name* into it, and several names when documents are merged — so matching on it is
 * string work with its own failure modes, and it belongs in its own change with its own tests
 * rather than mixed in with three exact id links.
 *
 * Every lookup carries the source record's `odoo_connection_id`. Odoo numbers each database from
 * one, so these ids collide between connected accounts as a matter of course; four walks that
 * matched on the id alone are what `CrossConnectionLinkTest` was written for, and this class does
 * not add a fifth. The company scope does not substitute for it: a caller holding
 * `reports.view_combined` may see companies from several accounts.
 *
 * Permissions are the caller's to pass in, and refusal is stated rather than silent. An order's
 * shipments are inventory information: a reader holding `sales.view` and not `inventory.view` gets
 * a reason, not an empty list that reads as "there were none".
 */
final class RelatedDocuments
{
    /**
     * Transfers raised from a sales order, newest promise first.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>}
     */
    public static function shipmentsOfSalesOrder(SalesOrder $order, User $user): array
    {
        if (! $user->hasPermission(Permissions::INVENTORY_VIEW)) {
            return self::refused();
        }

        return self::ok(self::transfers((int) $order->odoo_connection_id, 'sale_order_odoo_id', (int) $order->odoo_id));
    }

    /**
     * Receipts raised from a purchase order.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>}
     */
    public static function shipmentsOfPurchaseOrder(PurchaseOrder $order, User $user): array
    {
        if (! $user->hasPermission(Permissions::INVENTORY_VIEW)) {
            return self::refused();
        }

        return self::ok(self::transfers((int) $order->odoo_connection_id, 'purchase_order_odoo_id', (int) $order->odoo_id));
    }

    /**
     * The credit notes raised against an invoice, and — when the document in hand is itself a
     * credit note — the invoice it reverses.
     *
     * Both directions, because a reader arrives from either side and the question is the same one.
     * Odoo's `reversed_entry_odoo_id` points from the reversal to the thing reversed, so the two
     * directions are one column read two ways.
     *
     * A supplier document's reversals are payables information, so they need the payables
     * permission the document itself needs — and a related document of the other direction is
     * withheld and counted rather than dropped, so a figure is never quietly short.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, reverses: ?array<string, mixed>, reversed_by: list<array<string, mixed>>, withheld: int}
     */
    public static function reversalsOf(Invoice $invoice, User $user): array
    {
        if (! $user->hasPermission(Permissions::FINANCE_VIEW)) {
            return [
                'state' => 'not_permitted',
                'reason' => 'Seeing the documents behind this one needs permission to view invoices.',
                'reason_ar' => 'يتطلب عرض المستندات المرتبطة بهذا المستند صلاحية عرض الفواتير.',
                'reverses' => null,
                'reversed_by' => [],
                'withheld' => 0,
            ];
        }

        $payables = $user->hasPermission(Permissions::FINANCE_VIEW_PAYABLES);

        if (! $payables && in_array($invoice->move_type, Invoice::SUPPLIER_TYPES, true)) {
            return [
                'state' => 'not_permitted',
                'reason' => 'Seeing the documents behind a supplier bill needs permission to view payables.',
                'reason_ar' => 'يتطلب عرض المستندات المرتبطة بفاتورة مورّد صلاحية عرض الذمم الدائنة.',
                'reverses' => null,
                'reversed_by' => [],
                'withheld' => 0,
            ];
        }

        $connectionId = (int) $invoice->odoo_connection_id;
        $withheld = 0;

        $readable = static function (Invoice $other) use ($payables, &$withheld): bool {
            if ($payables || ! in_array($other->move_type, Invoice::SUPPLIER_TYPES, true)) {
                return true;
            }

            $withheld++;

            return false;
        };

        $reverses = null;

        if ($invoice->reversed_entry_odoo_id !== null) {
            $original = Invoice::query()
                ->where('odoo_connection_id', $connectionId)
                ->where('odoo_id', $invoice->reversed_entry_odoo_id)
                ->first();

            if ($original !== null && ! $readable($original)) {
                // Not the "not in the mirror" shape below: that would be a lie about why the
                // reader cannot see it. The document is there; it is not theirs to read.
                $original = null;
                $reverses = [
                    'id' => null,
                    'number' => null,
                    'state' => 'not_permitted',
                    'detail' => 'The document this reverses needs permission to view payables.',
                    'detail_ar' => 'يتطلب المستند الذي يعكسه هذا القيد صلاحية عرض الذمم الدائنة.',
                ];
            }

            $reverses ??= $original === null
                // Odoo says this reverses something the mirror has not reached. Saying so beats
                // saying nothing, which would read as a credit note that reverses no document.
                ? [
                    'id' => null,
                    'number' => null,
                    'state' => 'unavailable',
                    'detail' => 'The document this reverses is not in the mirror yet.',
                    'detail_ar' => 'المستند الذي يعكسه هذا القيد غير موجود في النسخة بعد.',
                ]
                : self::document($original);
        }

        $reversedBy = Invoice::query()
            ->where('odoo_connection_id', $connectionId)
            ->where('reversed_entry_odoo_id', $invoice->odoo_id)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get()
            ->filter($readable)
            ->map(static fn (Invoice $note): array => self::document($note))
            ->values()
            ->all();

        return [
            'state' => 'ok',
            'reason' => null,
            'reason_ar' => null,
            'reverses' => $reverses,
            'reversed_by' => $reversedBy,
            'withheld' => $withheld,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function transfers(int $connectionId, string $column, int $orderOdooId): array
    {
        return Shipment::query()
            ->where('odoo_connection_id', $connectionId)
            ->where($column, $orderOdooId)
            ->orderBy('scheduled_date')
            ->orderBy('id')
            ->get()
            ->map(static fn (Shipment $shipment): array => [
                'id' => $shipment->id,
                'number' => $shipment->name,
                'kind' => $shipment->picking_type_code,
                'state' => $shipment->state,
                'scheduled_date' => $shipment->scheduled_date?->toJSON(),
                'date_done' => $shipment->date_done?->toJSON(),
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private static function document(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->name,
            'state' => 'ok',
            'move_type' => $invoice->move_type,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'amount_total' => (string) $invoice->amount_total,
            'currency' => $invoice->currency_code,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>}
     */
    private static function ok(array $documents): array
    {
        return ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'documents' => $documents];
    }

    /** @return array{state: string, reason: string, reason_ar: string, documents: list<array<string, mixed>>} */
    private static function refused(): array
    {
        return [
            'state' => 'not_permitted',
            'reason' => 'Seeing the transfers behind this document needs permission to view inventory.',
            'reason_ar' => 'يتطلب عرض التحويلات المرتبطة بهذا المستند صلاحية عرض المخزون.',
            'documents' => [],
        ];
    }
}
