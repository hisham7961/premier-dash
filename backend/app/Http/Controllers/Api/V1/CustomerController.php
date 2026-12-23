<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\CustomerDirectory;
use App\Domain\Analytics\Kpi\CustomerProducts;
use App\Domain\Intelligence\Receivables\PaymentBehaviour;
use App\Domain\Intelligence\Segmentation\InvalidThresholds;
use App\Domain\Intelligence\Segmentation\RfmSegmentation;
use App\Domain\Intelligence\Segmentation\RfmSettings;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerListRequest;
use App\Http\Requests\CustomerProductsRequest;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Customers.
 *
 * A customer here is a commercial partner, not a contact row, so a hospital with three
 * delivery addresses is one customer and a contact that trades with both companies is one
 * customer with two companies behind it. The id in these URLs is therefore a commercial
 * identity and not a local primary key — a local key would differ per company and make the
 * same customer two different URLs.
 *
 * It is not the bare Odoo id either. Odoo numbers every database's partners from 1, so an Odoo
 * id names a partner only inside one account and two connected accounts collide on every one of
 * them. The id is the pair, as the token `<connectionId>:<odooId>` that {@see CounterpartyKey}
 * parses — a string, which is why the route constrains the parameter rather than typing it as a
 * number. A token that does not parse is a 404, never a fall back to the bare id: falling back
 * is the merge the pair exists to prevent.
 *
 * Figures are converted to the caller's reporting currency through the same aggregator the
 * dashboard uses, so the revenue shown against a customer is the revenue the dashboard
 * counted. Where a rate is missing for some trading day, the figure comes back unavailable
 * rather than partially converted.
 */
final class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerDirectory $directory,
        private readonly CustomerProducts $products,
        private readonly RfmSegmentation $segmentation,
        private readonly PaymentBehaviour $behaviour,
        private readonly CompanyContext $companies,
    ) {}

    public function index(CustomerListRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $page = max($request->integer('page', 1), 1);
        $perPage = min(max($request->integer('per_page', ListQuery::DEFAULT_PER_PAGE), 1), ListQuery::MAX_PER_PAGE);

        $view = (string) $request->string('view', 'all');

        $result = $this->directory->list($context, [
            'search' => $request->string('search')->trim()->value() ?: null,
            'sort' => (string) $request->string('sort', 'revenue'),
            'direction' => (string) $request->string('direction', 'desc'),
            'company_id' => $request->filled('company_id') ? $request->integer('company_id') : null,
            'view' => $view,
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
                // Present only when the ranking asked for was refused: sorting by a converted
                // figure means converting one for every customer in the window, and past the
                // engine's own fold ceiling that is declined rather than attempted. The page is
                // still served, ordered by last order, and this says so rather than leaving the
                // owner to wonder why the list is not in the order they clicked for.
                'ranking' => $result['ranking'] ?? null,
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => $context->range,
                'company_scope' => $context->companyIds,
                // Said plainly, because an owner who opens "Customers" and sees 40 names when
                // they have 300 should know why rather than assume the sync is broken.
                'view' => $view,
                'views' => CustomerDirectory::VIEWS,
                'scope_note' => match ($view) {
                    'all' => 'Every customer the mirror holds for your companies, whether or not they traded in the selected period. Revenue and orders are for the period.',
                    'active' => 'Customers with a confirmed order or a posted invoice inside the selected period.',
                    'with_orders' => 'Customers with a confirmed sales order inside the selected period.',
                    'with_invoices' => 'Customers with a posted invoice or credit note at any time.',
                    'outstanding' => 'Customers with a posted invoice that still has an open balance.',
                    'dormant' => 'Customers who traded before but have no confirmed order or posted invoice in the selected period.',
                    'suppliers' => 'Partners Odoo ranks as suppliers, or with a purchase order or vendor bill. Revenue columns are customer revenue.',
                    default => null,
                },
            ],
        ]);
    }

    public function show(CustomerListRequest $request, string $customer): JsonResponse
    {
        $context = $request->metricContext();
        $identity = CounterpartyKey::tryParse($customer);

        // A malformed token answers exactly as an unknown customer does, for the reason the
        // 404 below gives: the shape of the id must not be a way to learn what exists.
        abort_if($identity === null, 404);

        $profile = $this->directory->profile($context, $identity);

        // Not found and not permitted are the same answer on purpose: an identity that exists
        // only in a company the caller cannot see must not be distinguishable from one that
        // does not exist, or the 404/403 difference becomes a directory of the other company.
        abort_if($profile === null, 404);

        $documents = $this->directory->recentDocuments($context, $identity);

        return response()->json([
            'data' => [
                ...$profile,
                /*
                 * V3 §21's "company" and "connection" on opening a customer.
                 *
                 * An identity is not one row, so `companies` is a list: a hospital that buys
                 * from two of the owner's companies is one customer with two companies behind
                 * it. The list is what the profile already resolved under this reader's scope,
                 * narrowed again to the grant inside the resource.
                 */
                'source' => RecordSourceResource::forIdentity(
                    $this->companies,
                    $profile['company_ids'] ?? [],
                    // The account the identity itself names, rather than a guess from how many
                    // accounts the reader's scope spans. See `forIdentity()`.
                    $identity->connectionId,
                ),
                'recent_orders' => $documents['orders']->map(fn (SalesOrder $order): array => [
                    'id' => $order->id,
                    'number' => $order->name,
                    'company_id' => $order->company_id,
                    'date' => $order->date_order?->toIso8601String(),
                    'state' => $order->state,
                    'invoice_status' => $order->invoice_status,
                    'currency' => $order->currency_code,
                    'currency_decimals' => CurrencyPrecision::for($order->currency_code, (int) $order->odoo_connection_id),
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
                    'currency_decimals' => CurrencyPrecision::for($invoice->currency_code, (int) $invoice->odoo_connection_id),
                    'amount_total' => (string) $invoice->amount_total,
                    'amount_residual' => (string) $invoice->amount_residual,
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
                /*
                 * The gate that actually emptied the list, which is not the one this asked.
                 *
                 * `CustomerDirectory::recentDocuments()` fills `payments` behind `finance.view`,
                 * and says in its own comment why the stricter key was wrong: the `payments`
                 * report publishes every one of these rows for every customer at once on
                 * `finance.view`, so withholding one customer's receipts from a reader who can
                 * already list them protected nothing. This line kept asking for
                 * `finance.view_receivables`, so the two disagreed in both directions — a reader
                 * with `finance.view` alone was handed the receipts together with a flag saying
                 * they had been withheld, and a reader with receivables but not `finance.view`
                 * was handed an empty list with no reason at all, which reads as "no payments"
                 * rather than "not shown to you". One key, read from the same place.
                 */
                'payments_unavailable_reason' => $request->user()->hasPermission(Permissions::FINANCE_VIEW)
                    ? null
                    : 'not_permitted',
                // Where this customer stands and how they settle, both carrying the rule or
                // the caveat that produced them rather than a bare label.
                'segment' => $this->segmentation->forCustomer($context, $identity),
                'payment_behaviour' => $this->behaviour->forCustomer($context, $identity),
            ],
            'meta' => [
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => $context->range,
                'company_scope' => $context->companyIds,
                /*
                 * `payment_behaviour` does not follow the period pill, and says so.
                 *
                 * `PaymentBehaviour::settlements()` carries no date predicate at all: it measures
                 * every fully settled invoice in the mirror, deliberately, because a customer's
                 * habit of paying late is not a fact about a month. The sibling endpoint that
                 * publishes the same aggregate has always carried this sentence; this one sent
                 * the figures with a `range` beside them and nothing to say the range was not
                 * theirs — next to a segment panel whose own window note is printed out loud.
                 */
                'payment_behaviour_range_note' => 'Every settled invoice in the mirror, not only the selected period.',
                'payment_behaviour_range_note_ar' => 'كل فاتورة مسدَّدة في النسخة المرآة، لا الفترة المحددة وحدها.',
            ],
        ]);
    }

    /**
     * What this customer buys: their invoice lines, grouped by product.
     *
     * Note ٣'s second request, in the owner's own words — "بدي تضيفلي خيار المنتجات، يعني لنعرف
     * شو المنتجات اللي بسحبها أو مهتم فيها". A separate endpoint rather than another key on
     * `show()`, because the profile is loaded on every visit to a customer and this is loaded
     * only when the reader opens the tab: a distributor's biggest customer has thousands of
     * invoice lines behind this answer and nobody should pay for them to read a phone number.
     *
     * The 404 is the profile's own. An identity that exists only in a company the caller cannot
     * see must answer exactly as one that does not exist, for the reason `show()` gives: the
     * difference between 404 and 403 would otherwise be a directory of the other company's
     * customers, and a route that answered it differently from `show()` would be that directory
     * however carefully `show()` guarded it.
     */
    public function products(CustomerProductsRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $identity = CounterpartyKey::tryParse((string) $request->route('customer'));

        abort_if($identity === null, 404);
        abort_if($this->directory->profile($context, $identity) === null, 404);

        $basis = (string) $request->string('basis', 'all_time');
        $result = $this->products->forCustomer(
            $context,
            $identity,
            $basis,
            min(max($request->integer('limit', CustomerProducts::DEFAULT_LIMIT), 1), CustomerProducts::MAX_LIMIT),
        );

        return response()->json([
            'data' => $result['rows'],
            'meta' => [
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'range' => $context->range,
                'company_scope' => $context->companyIds,
                /*
                 * Which period this answers for, named rather than assumed.
                 *
                 * The default is the whole trading history, because the question the owner asked
                 * — every product this customer takes — is a fact about the customer and not
                 * about the month the page happens to be filtered to, the same choice the
                 * segmentation panel on this screen already makes. `basis=period` narrows it to
                 * the selected range for a reader who wants that instead, and the clients say
                 * which they are looking at: a list that silently followed or silently ignored
                 * the range picker above it would be read as the other one half the time.
                 */
                'basis' => $basis === 'period' ? 'period' : 'all_time',
                // Net of tax or gross, as the reader's own tax basis asked — the same switch the
                // profile's invoiced tile answers to.
                'tax_basis' => $context->includeTax ? 'including_tax' : 'excluding_tax',
                // The exact decimal sum of the rows, so a reader adding up the column agrees
                // with it. Null when there is nothing to total.
                'total' => $result['total'],
                // How many products there are, against however many are returned: a truncated
                // list has to be able to say it is one. Null where the aggregation was refused,
                // never zero — see `CustomerProducts::nothing()`.
                'products' => $result['products'],
                'shown' => count($result['rows']),
                'limit' => min(max($request->integer('limit', CustomerProducts::DEFAULT_LIMIT), 1), CustomerProducts::MAX_LIMIT),
                /*
                 * Lines Odoo wrote with no product on them — a delivery charge typed by hand, or
                 * a product this mirror has not got a row for yet. Stated because the list below
                 * does not account for them, and a reader comparing it against the invoice total
                 * would otherwise be looking for a discrepancy that is explained right here.
                 */
                'lines_without_product' => $result['lines_without_product'],
                'unavailable_reason' => $result['unavailable_reason'],
                'ceiling' => $result['ceiling'],
                'source_note' => 'Posted customer invoices and credit notes. A credit note subtracts, through Odoo\'s own sign, so a product bought ten times and returned twice reads as eight. Confirmed orders that have not been invoiced are not counted.',
            ],
        ]);
    }

    /**
     * The segmentation: the distribution, the rule table, the thresholds, and who is where.
     *
     * The rules and thresholds are part of the answer, not a separate settings call, because a
     * segment name without its rule is an opinion with no working shown.
     */
    public function segments(CustomerListRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $limit = min(max($request->integer('limit', 200), 1), 500);
        $result = $this->segmentation->run($context, limit: $limit);

        return response()->json([
            'data' => [
                'state' => $result['state'],
                'reason' => $result['reason'],
                'window' => $result['window'],
                'segments' => $result['segments'],
                'rules' => $result['rules'],
                'customers' => $result['customers'],
                'coverage' => $result['coverage'],
            ],
            'meta' => [
                'thresholds' => $result['settings'],
                'thresholds_are_default' => $result['settings']->isDefault(),
                // The segmentation window is its own; it does not follow the page filter, and
                // saying so is cheaper than fielding the question.
                'window_note' => 'Segments describe the customer over the configured window, not the selected date range.',
                'currency' => $result['settings']->currency,
                'company_scope' => $context->companyIds,
            ],
        ]);
    }

    /** Change the thresholds. Nothing is stored per customer, so the next read re-segments. */
    public function updateThresholds(Request $request): JsonResponse
    {
        $request->validate([
            'window_days' => ['sometimes', 'integer'],
            'recency_days' => ['sometimes', 'array', 'size:4'],
            'recency_days.*' => ['numeric'],
            'frequency_orders' => ['sometimes', 'array', 'size:4'],
            'frequency_orders.*' => ['numeric'],
            'monetary_amounts' => ['sometimes', 'array', 'size:4'],
            'monetary_amounts.*' => ['numeric'],
            'currency' => ['sometimes', ...Currency::codeRules()],
        ]);

        try {
            /*
             * Who changed the thresholds, named by whatever they actually sign in with.
             *
             * `->email` until note ٤: an account may now have no address at all, because the
             * owner creates accounts by hand with a username and hands them over, so the stamp
             * on a threshold change was null for exactly the accounts he makes most — and a
             * settings record that cannot say who last moved it is the one thing it is for.
             * `signInLabel()` is the address where there is one and the username otherwise.
             */
            $settings = RfmSettings::fromArray($request->all(), RfmSettings::current())
                ->save($request->user()?->signInLabel());
        } catch (InvalidThresholds $invalid) {
            // InvalidThresholds is thrown only by this application's own threshold validation,
            // and its message is a sentence written here about the value the caller just sent
            // ("recency_days must ascend"). It reaches no driver, no connection string and no
            // third-party library, and the owner needs to read which rule their own input
            // broke. Shaped as a Laravel validation error so the clients can key it to a field.
            return response()->json([
                // @redaction-exempt — this application's own validation sentence, as above.
                'message' => $invalid->getMessage(),
                'message_ar' => $invalid->arabic,
                // @redaction-exempt — the same sentence, under the field it is about.
                'errors' => [$invalid->field => [app()->getLocale() === 'ar' ? $invalid->arabic : $invalid->getMessage()]],
            ], 422);
        }

        return response()->json(['data' => $settings, 'meta' => ['thresholds_are_default' => $settings->isDefault()]]);
    }

    /** Who settles late, measured from the ledger. */
    public function paymentBehaviour(CustomerListRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $result = $this->behaviour->ranking($context, min(max($request->integer('limit', 20), 1), 100));

        return response()->json([
            'data' => $result,
            'meta' => [
                'company_scope' => $context->companyIds,
                'range_note' => 'Every settled invoice in the mirror, not only the selected period.',
            ],
        ]);
    }
}
