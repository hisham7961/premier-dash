<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\SupplierDirectory;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierListRequest;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use Illuminate\Http\JsonResponse;

/**
 * Suppliers.
 *
 * A supplier is a commercial partner, not a contact row, so a distributor with three
 * warehouses is one supplier. The id in these URLs is the Odoo commercial partner id, not a
 * local primary key — a local key would differ per company and make the same supplier two
 * different URLs.
 *
 * `committed` on every row is the value of purchase orders placed, not money spent. Expense
 * comes from posted accounting entries and lives on the finance endpoints. The two are
 * labelled apart here because an owner who reads one as the other will think the month cost
 * roughly twice what it did.
 */
final class SupplierController extends Controller
{
    public function __construct(
        private readonly SupplierDirectory $directory,
        private readonly CompanyContext $companies,
    ) {}

    public function index(SupplierListRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $page = max($request->integer('page', 1), 1);
        $perPage = min(max($request->integer('per_page', ListQuery::DEFAULT_PER_PAGE), 1), ListQuery::MAX_PER_PAGE);
        $sort = (string) $request->string('sort', 'committed');
        $direction = (string) $request->string('direction', 'desc');

        $result = $this->directory->list($context, [
            'search' => $request->string('search')->trim()->value() ?: null,
            'sort' => $sort,
            'direction' => $direction,
            'company_id' => $request->filled('company_id') ? $request->integer('company_id') : null,
        ], $page, $perPage);

        return response()->json([
            'data' => $result['rows'],
            'meta' => [
                'total' => $result['total'],
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
                'sort' => $sort,
                'direction' => $direction,
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => $context->range,
                'company_scope' => $context->companyIds,
                // Said plainly, because an owner who opens "Suppliers" and sees 9 names when
                // they deal with 40 should know why rather than assume the sync is broken.
                'scope_note' => 'Suppliers with confirmed purchase orders inside the selected period. Widen the date range to see dormant ones.',
                'committed_note' => 'Committed is the value of confirmed purchase orders, not money spent.',
            ],
        ]);
    }

    public function show(SupplierListRequest $request, string $supplier): JsonResponse
    {
        $context = $request->metricContext();
        $identity = CounterpartyKey::tryParse($supplier);

        // The id is the pair `(odoo_connection_id, commercial partner Odoo id)` as a token, for
        // the reason {@see CounterpartyKey} gives. A malformed one answers as an unknown
        // supplier does, so the shape of the id is not a way to learn what exists.
        abort_if($identity === null, 404);

        $profile = $this->directory->profile($context, $identity);

        // Not found and not permitted are the same answer on purpose: an identity that exists
        // only in a company the caller cannot see must not be distinguishable from one that
        // does not exist, or the 404/403 difference becomes a directory of the other company.
        abort_if($profile === null, 404);

        $documents = $this->directory->recentDocuments($context, $identity);
        $canSeePayables = $request->user()->hasPermission(Permissions::FINANCE_VIEW_PAYABLES);

        return response()->json([
            'data' => [
                ...$profile,
                /*
                 * V3 §25's supplier profile, said the way §21 says it for a customer: which of
                 * the owner's companies buy from this supplier, and which Odoo account the
                 * identity was read out of. A list, because one supplier commonly supplies
                 * more than one of the companies.
                 */
                'source' => RecordSourceResource::forIdentity(
                    $this->companies,
                    $profile['company_ids'] ?? [],
                    $identity->connectionId,
                ),
                'recent_orders' => $documents['orders']->map(fn (PurchaseOrder $order): array => [
                    'id' => $order->id,
                    'number' => $order->name,
                    'company_id' => $order->company_id,
                    'date' => $order->date_order?->toIso8601String(),
                    'expected_date' => $order->date_planned?->toIso8601String(),
                    'state' => $order->state,
                    'receipt_status' => $order->receipt_status,
                    'invoice_status' => $order->invoice_status,
                    'currency' => $order->currency_code,
                    'currency_decimals' => CurrencyPrecision::for($order->currency_code, (int) $order->odoo_connection_id),
                    'amount_total' => (string) $order->amount_total,
                    'supplier_reference' => $order->partner_ref,
                ])->all(),
                'recent_bills' => $documents['bills']->map(fn (Invoice $bill): array => [
                    'id' => $bill->id,
                    'number' => $bill->name,
                    'company_id' => $bill->company_id,
                    'move_type' => $bill->move_type,
                    'is_credit_note' => $bill->isCreditNote(),
                    'invoice_date' => $bill->invoice_date?->toDateString(),
                    'due_date' => $bill->invoice_date_due?->toDateString(),
                    'payment_state' => $bill->payment_state,
                    'currency' => $bill->currency_code,
                    'currency_decimals' => CurrencyPrecision::for($bill->currency_code, (int) $bill->odoo_connection_id),
                    // Flipped to read as an amount owed rather than an Odoo ledger sign.
                    'amount_total' => (string) $bill->amount_total,
                    'amount_residual' => (string) $bill->amount_residual,
                ])->all(),
                'recent_payments' => $documents['payments']->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'reference' => $payment->name,
                    'company_id' => $payment->company_id,
                    'date' => $payment->date?->toDateString(),
                    'currency' => $payment->currency_code,
                    'currency_decimals' => CurrencyPrecision::for($payment->currency_code, (int) $payment->odoo_connection_id),
                    'amount' => (string) $payment->amount,
                    'memo' => $payment->memo,
                ])->all(),
                'payables_unavailable_reason' => $canSeePayables ? null : 'not_permitted',
            ],
            'meta' => [
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => $context->range,
                'company_scope' => $context->companyIds,
                'committed_note' => 'Committed is the value of confirmed purchase orders, not money spent.',
            ],
        ]);
    }
}
