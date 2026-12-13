<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CustomerDirectory;
use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerListRequest;
use App\Http\Support\ListQuery;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;

/**
 * Customers.
 *
 * A customer here is a commercial partner, not a contact row, so a hospital with three
 * delivery addresses is one customer and a contact that trades with both companies is one
 * customer with two companies behind it. The id in these URLs is therefore the Odoo
 * commercial partner id, not a local primary key — a local key would differ per company and
 * make the same customer two different URLs.
 *
 * Figures are converted to the caller's reporting currency through the same aggregator the
 * dashboard uses, so the revenue shown against a customer is the revenue the dashboard
 * counted. Where a rate is missing for some trading day, the figure comes back unavailable
 * rather than partially converted.
 */
final class CustomerController extends Controller
{
    public function __construct(private readonly CustomerDirectory $directory) {}

    public function index(CustomerListRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $page = max($request->integer('page', 1), 1);
        $perPage = min(max($request->integer('per_page', ListQuery::DEFAULT_PER_PAGE), 1), ListQuery::MAX_PER_PAGE);

        $result = $this->directory->list($context, [
            'search' => $request->string('search')->trim()->value() ?: null,
            'sort' => (string) $request->string('sort', 'revenue'),
            'direction' => (string) $request->string('direction', 'desc'),
            'company_id' => $request->filled('company_id') ? $request->integer('company_id') : null,
        ], $page, $perPage);

        return response()->json([
            'data' => $result['rows'],
            'meta' => [
                'total' => $result['total'],
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
                'sort' => (string) $request->string('sort', 'revenue'),
                'direction' => (string) $request->string('direction', 'desc'),
                'currency' => $context->reportingCurrency,
                'range' => $context->range,
                'company_scope' => $context->companyIds,
                // Said plainly, because an owner who opens "Customers" and sees 40 names when
                // they have 300 should know why rather than assume the sync is broken.
                'scope_note' => 'Customers that traded inside the selected period. Widen the date range to see dormant ones.',
            ],
        ]);
    }

    public function show(CustomerListRequest $request, int $customer): JsonResponse
    {
        $context = $request->metricContext();
        $profile = $this->directory->profile($context, $customer);

        // Not found and not permitted are the same answer on purpose: an identity that exists
        // only in a company the caller cannot see must not be distinguishable from one that
        // does not exist, or the 404/403 difference becomes a directory of the other company.
        abort_if($profile === null, 404);

        $documents = $this->directory->recentDocuments($context, $customer);

        return response()->json([
            'data' => [
                ...$profile,
                'recent_orders' => $documents['orders']->map(fn (SalesOrder $order): array => [
                    'id' => $order->id,
                    'number' => $order->name,
                    'company_id' => $order->company_id,
                    'date' => $order->date_order?->toIso8601String(),
                    'state' => $order->state,
                    'invoice_status' => $order->invoice_status,
                    'currency' => $order->currency_code,
                    'amount_total' => (string) $order->amount_total,
                ])->all(),
                'recent_invoices' => $documents['invoices']->map(fn (Invoice $invoice): array => [
                    'id' => $invoice->id,
                    'number' => $invoice->name,
                    'company_id' => $invoice->company_id,
                    'move_type' => $invoice->move_type,
                    'is_credit_note' => $invoice->isCreditNote(),
                    'invoice_date' => $invoice->invoice_date?->toDateString(),
                    'due_date' => $invoice->invoice_date_due?->toDateString(),
                    'payment_state' => $invoice->payment_state,
                    'currency' => $invoice->currency_code,
                    'amount_total' => (string) $invoice->amount_total,
                    'amount_residual' => (string) $invoice->amount_residual,
                ])->all(),
                'recent_payments' => $documents['payments']->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'reference' => $payment->name,
                    'company_id' => $payment->company_id,
                    'date' => $payment->date?->toDateString(),
                    'currency' => $payment->currency_code,
                    'amount' => (string) $payment->amount,
                    'memo' => $payment->memo,
                ])->all(),
                'payments_unavailable_reason' => $request->user()->hasPermission(Permissions::FINANCE_VIEW_RECEIVABLES)
                    ? null
                    : 'not_permitted',
            ],
            'meta' => [
                'currency' => $context->reportingCurrency,
                'range' => $context->range,
                'company_scope' => $context->companyIds,
            ],
        ]);
    }
}
