<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The supplier list and the supplier profile.
 *
 * Three things here are not the mirror image of the customer side, and getting any of them
 * wrong would put a confident wrong number on the owner's screen.
 *
 * **A purchase order is a commitment, not an expense.** Nothing in this class belongs in a
 * profit figure or an expense figure; those come from posted accounting entries. `committed`
 * is what has been ordered, `billed` is what the supplier has invoiced, `paid` is what has
 * left the bank, and `open_payable` is what is still owed. Four different questions, named
 * separately on purpose — an owner who reads a commitment as spend will think the month cost
 * twice what it did.
 *
 * **Payables are shown as positive.** Odoo signs a vendor bill negative (`amount_total_signed`
 * on an `in_invoice` is below zero, and a refund above), because its ledger nets purchases
 * against sales. An owner asked "what do we owe this supplier" expects 12,000 and not
 * -12,000, so the sign is flipped once, at the aggregate, after refunds have netted off
 * inside it. Flipping per row instead would make a credit note *increase* the payable.
 *
 * **`purchase.order` carries no commercial partner.** Odoo's own model has no such field, so
 * unlike sales orders and invoices there is no column to group on. The identity is resolved
 * through the partner mirror instead — by join for the list, by contact-id set for one
 * supplier — which is the same route {@see PartnerIdentity} already takes for payments.
 *
 * Every money figure folds through {@see MoneyAggregator}, so a supplier billing in AED to one
 * company and KWD to another has one honest total, or an explicitly unavailable one when a
 * rate for some day is missing. There is no partial total.
 */
class SupplierDirectory
{
    /**
     * The identity expression on `invoices`, which has its own commercial column.
     *
     * The pair `(odoo_connection_id, COALESCE(commercial_partner_odoo_id, partner_odoo_id))` as
     * the token {@see CounterpartyKey} parses, not the commercial id alone. Keyed on the id, two
     * accounts' partner 42 were one supplier: the directory returned one row named after
     * whichever account sorted first, carrying KWD 800.000 of committed spend that was one
     * business's 250 and another's 550. Odoo numbers every database's partners from 1, so that
     * collision is every partner once a second account is connected, not a corner case.
     */
    private const INVOICE_IDENTITY = "odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || COALESCE(commercial_partner_odoo_id, partner_odoo_id)";

    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly PartnerIdentity $partners,
    ) {}

    /**
     * Suppliers committed to in the window, largest commitment first by default.
     *
     * @param  array{search?: ?string, sort?: string, direction?: string, company_id?: ?int}  $options
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function list(MetricContext $context, array $options = [], int $page = 1, int $perPage = 25): array
    {
        if (! $context->hasCompanies() || ! $context->can(Permissions::PURCHASES_VIEW)) {
            return ['rows' => [], 'total' => 0];
        }

        $companyIds = PartnerIdentity::narrow($context, $options['company_id'] ?? null);

        if ($companyIds === []) {
            return ['rows' => [], 'total' => 0];
        }

        $sort = mb_strtolower((string) ($options['sort'] ?? 'committed'));
        $descending = mb_strtolower((string) ($options['direction'] ?? 'desc')) !== 'asc';
        $search = trim((string) ($options['search'] ?? ''));

        $matching = $search === '' ? null : $this->partners->matching($companyIds, $search);

        if ($matching === []) {
            return ['rows' => [], 'total' => 0];
        }

        $offset = max(0, ($page - 1) * $perPage);

        // Name, order count and last order are properties of rows the database already holds,
        // so the page is cut in SQL. The money sorts cannot be: a supplier billing in two
        // currencies has no total until both legs are converted at the rate for their own
        // dates, and a conversion can legitimately fail. Those fold in PHP over every
        // supplier that traded in the window — the honest cost of refusing to add dinars to
        // dirhams, bounded by the number of (identity, currency, day, company) groups.
        if (in_array($sort, ['name', 'orders', 'last_order'], true)) {
            $candidates = $this->candidates($context, $companyIds, $matching, $sort, $descending, $perPage, $offset);

            return [
                'rows' => $this->decorate($context, $companyIds, array_keys($candidates), $candidates),
                'total' => $this->candidateCount($context, $companyIds, $matching),
            ];
        }

        $candidates = $this->candidates($context, $companyIds, $matching, $sort, $descending);
        $identities = array_keys($candidates);

        $committed = $this->committedBySupplier($context, $companyIds, $identities);
        $payables = $context->can(Permissions::FINANCE_VIEW_PAYABLES)
            ? $this->openPayableBySupplier($context, $companyIds, only: $identities)
            : [];

        $ranked = [];

        foreach ($identities as $identity) {
            $ranked[] = [
                'identity' => $identity,
                // The value it sorts by, worked out once rather than inside every comparison:
                // a sort over every supplier in the window is tens of thousands of comparisons.
                'rank' => PartnerIdentity::rankOf($sort === 'payable'
                    ? ($payables[$identity] ?? Metric::ok(BigDecimal::zero()))
                    : ($committed[$identity] ?? Metric::ok(BigDecimal::zero()))),
            ];
        }

        usort($ranked, static fn (array $a, array $b): int => $descending
            ? PartnerIdentity::compareRanks($b['rank'], $a['rank'])
            : PartnerIdentity::compareRanks($a['rank'], $b['rank']));

        return [
            'rows' => $this->decorate(
                $context,
                $companyIds,
                array_column(array_slice($ranked, $offset, $perPage), 'identity'),
                $candidates,
                $committed,
                $payables,
            ),
            'total' => count($identities),
        ];
    }

    /**
     * One supplier, in full.
     *
     * Returns null when the identity has no purchasing inside the caller's companies — which
     * is also the answer for an identity that exists only in a company the caller cannot see,
     * so probing for one is indistinguishable from asking for a stranger.
     *
     * @return array<string, mixed>|null
     */
    public function profile(MetricContext $context, CounterpartyKey $identity): ?array
    {
        if (! $context->hasCompanies() || ! $context->can(Permissions::PURCHASES_VIEW)) {
            return null;
        }

        $companyIds = $context->companyIds;
        $profile = $this->partners->profilesFor([(string) $identity], $companyIds)[(string) $identity] ?? null;

        if ($profile === null) {
            return null;
        }

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';
        $lifetime = $this->orderQuery($companyIds, $identity);
        $window = (clone $lifetime)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive());

        $activity = $this->activity($companyIds, $identity);
        $canSeePayables = $context->can(Permissions::FINANCE_VIEW_PAYABLES);

        return [
            'id' => (string) $identity,
            ...$profile,
            'lifetime' => [
                'committed' => $this->aggregator->sum($lifetime, $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
                'orders' => $activity['orders'],
                'first_order_at' => $activity['first_order'],
                'last_order_at' => $activity['last_order'],
            ],
            'window' => [
                'range' => $context->range,
                'committed' => $this->aggregator->sum($window, $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
                'billed' => $this->aggregator->sum(
                    $this->billQuery($companyIds, $identity)
                        ->where('invoice_date', '>=', $context->range->startDate())
                        ->where('invoice_date', '<=', $context->range->endDate()),
                    // Negated once, at the aggregate: see the note on this class. And read on
                    // the same tax basis as `committed` above it, which is the figure a reader
                    // compares it against — see `CustomerDirectory`, where the invoiced tile had
                    // the same defect.
                    $context->includeTax ? '-amount_total_signed' : '-amount_untaxed_signed',
                    // And read in the company's own currency, because that is what Odoo's
                    // `*_signed` columns hold — see `CustomerDirectory`, where the same pairing
                    // was wrong in the same way and by the same exchange rate.
                    'company_currency_code',
                    'invoice_date',
                    $context->reportingCurrency,
                ),
                'paid' => $this->aggregator->sum(
                    $this->paymentQuery($companyIds, $identity)
                        ->where('date', '>=', $context->range->startDate())
                        ->where('date', '<=', $context->range->endDate()),
                    'amount',
                    'currency_code',
                    'date',
                    $context->reportingCurrency,
                ),
            ],
            'open_payable' => $canSeePayables
                ? ($this->openPayableBySupplier($context, $companyIds, $identity)[(string) $identity] ?? Metric::ok(BigDecimal::zero()))
                : Metric::unavailable(Unavailable::NOT_PERMITTED),
            'aging' => $canSeePayables ? $this->aging($context, $companyIds, $identity) : null,
            // What has been ordered but not yet received, and ordered but not yet billed.
            // The two questions an owner actually opens a supplier page to ask.
            'open_commitments' => $this->openCommitments($context, $companyIds, $identity),
        ];
    }

    /**
     * Recent documents for one supplier, for the profile's three tabs.
     *
     * @return array{orders: Collection<int, PurchaseOrder>, bills: Collection<int, Invoice>, payments: Collection<int, Payment>}
     */
    public function recentDocuments(MetricContext $context, CounterpartyKey $identity, int $limit = 10): array
    {
        $companyIds = $context->companyIds;

        return [
            'orders' => $this->orderQuery($companyIds, $identity)
                ->orderByDesc('date_order')->orderByDesc('id')->limit($limit)->get(),
            'bills' => $context->can(Permissions::FINANCE_VIEW_PAYABLES)
                ? $this->billQuery($companyIds, $identity)
                    ->orderByDesc('invoice_date')->orderByDesc('id')->limit($limit)->get()
                : new Collection,
            'payments' => $context->can(Permissions::FINANCE_VIEW_PAYABLES)
                ? $this->paymentQuery($companyIds, $identity)
                    ->orderByDesc('date')->orderByDesc('id')->limit($limit)->get()
                : new Collection,
        ];
    }

    /**
     * Ordered but not yet received, and ordered but not yet billed.
     *
     * Both read off Odoo's own status fields rather than comparing quantities here. Odoo
     * decides what "fully received" means for an order with a tolerance or a partial return,
     * and a second definition written in this codebase would drift from it.
     *
     * @return array<string, mixed>
     */
    private function openCommitments(MetricContext $context, array $companyIds, CounterpartyKey $identity): array
    {
        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';
        $base = fn (): Builder => $this->orderQuery($companyIds, $identity);

        return [
            'awaiting_receipt' => $this->aggregator->sum(
                $base()->whereIn('receipt_status', ['pending', 'partial']),
                $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency,
            ),
            'awaiting_bill' => $this->aggregator->sum(
                $base()->where('invoice_status', 'to invoice'),
                $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency,
            ),
            'orders_awaiting_receipt' => (int) $base()->whereIn('receipt_status', ['pending', 'partial'])->count(),
            'orders_awaiting_bill' => (int) $base()->where('invoice_status', 'to invoice')->count(),
        ];
    }

    /**
     * Fill in one page of suppliers: contact details, money, activity.
     *
     * @param  list<int>  $identities
     * @param  array<int, array{name: string, orders: int, first_order: ?string, last_order: ?string}>  $candidates
     * @param  array<int, Metric>  $committed
     * @param  array<int, Metric>  $payables
     * @return list<array<string, mixed>>
     */
    private function decorate(
        MetricContext $context,
        array $companyIds,
        array $identities,
        array $candidates,
        array $committed = [],
        array $payables = [],
    ): array {
        if ($identities === []) {
            return [];
        }

        $canSeePayables = $context->can(Permissions::FINANCE_VIEW_PAYABLES);
        $committed = $committed !== [] ? $committed : $this->committedBySupplier($context, $companyIds, $identities);

        if ($payables === [] && $canSeePayables) {
            $payables = $this->openPayableBySupplier($context, $companyIds, only: $identities);
        }

        $profiles = $this->partners->profilesFor($identities, $companyIds);
        $rows = [];

        foreach ($identities as $identity) {
            $profile = $profiles[$identity] ?? null;

            // The candidate query joins the partner mirror, so an identity with no contact
            // row is not a candidate at all. This guards the money path, read separately.
            if ($profile === null) {
                continue;
            }

            $candidate = $candidates[$identity] ?? null;

            $rows[] = [
                'id' => (string) $identity,
                'name' => $profile['name'],
                'is_company' => $profile['is_company'],
                'email' => $profile['email'],
                'phone' => $profile['phone'],
                'city' => $profile['city'],
                'country' => $profile['country_name'],
                'company_ids' => $profile['company_ids'],
                'committed' => $committed[$identity] ?? Metric::ok(BigDecimal::zero()),
                'orders' => $candidate['orders'] ?? 0,
                'first_order_at' => $candidate['first_order'] ?? null,
                'last_order_at' => $candidate['last_order'] ?? null,
                'open_payable' => $canSeePayables
                    ? ($payables[$identity] ?? Metric::ok(BigDecimal::zero()))
                    : Metric::unavailable(Unavailable::NOT_PERMITTED),
            ];
        }

        return $rows;
    }

    /**
     * Suppliers ordered from in the window, with the aggregates SQL can answer alone.
     *
     * @param  list<string>|null  $matching
     * @return array<string, array{name: string, orders: int, first_order: ?string, last_order: ?string}>
     */
    private function candidates(
        MetricContext $context,
        array $companyIds,
        ?array $matching,
        string $sort,
        bool $descending,
        ?int $limit = null,
        int $offset = 0,
    ): array {
        $direction = $descending ? 'desc' : 'asc';

        $query = $this->candidateQuery($context, $companyIds, $matching)
            ->selectRaw(
                'supplier.identity as identity, supplier.display_name as display_name, COUNT(*) as orders, '
                .'MIN('.BusinessTime::localDate('date_order').') as first_order, '
                .'MAX('.BusinessTime::localDate('date_order').') as last_order'
            )
            ->groupByRaw('supplier.identity, supplier.display_name');

        $query = match ($sort) {
            'name' => $query->orderByRaw('supplier.display_name '.$direction),
            'orders' => $query->orderByRaw('COUNT(*) '.$direction),
            'last_order' => $query->orderByRaw('MAX('.BusinessTime::localDate('date_order').') '.$direction),
            // The money sorts rank in PHP; this ordering only makes paging stable.
            default => $query->orderByRaw('supplier.identity asc'),
        };

        // A stable tie-break. Without one, two suppliers with the same name or the same order
        // count can swap places between pages, so one is shown twice and another never.
        $query->orderByRaw('supplier.identity asc');

        if ($limit !== null) {
            $query->limit($limit)->offset($offset);
        }

        $out = [];

        foreach ($query->get() as $row) {
            $out[(string) $row->identity] = [
                'name' => (string) $row->display_name,
                'orders' => (int) $row->orders,
                'first_order' => $row->first_order ? CarbonImmutable::parse($row->first_order)->toIso8601String() : null,
                'last_order' => $row->last_order ? CarbonImmutable::parse($row->last_order)->toIso8601String() : null,
            ];
        }

        return $out;
    }

    /** @param  list<string>|null  $matching */
    private function candidateCount(MetricContext $context, array $companyIds, ?array $matching): int
    {
        return (int) $this->candidateQuery($context, $companyIds, $matching)
            ->distinct()
            ->count(DB::raw('supplier.identity'));
    }

    /**
     * @param  list<string>|null  $matching
     * @return Builder<PurchaseOrder>
     */
    private function candidateQuery(MetricContext $context, array $companyIds, ?array $matching): Builder
    {
        return $this->orderQuery($companyIds)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive())
            // The identity has to come from the partner mirror: purchase.order has no
            // commercial partner field of its own.
            ->joinSub(
                $this->partners->contacts($companyIds),
                'supplier',
                /*
                 * On the account as well as the id. `contacts()` holds one row per
                 * (account, contact) now that the identity is a pair, so joining on the Odoo id
                 * alone would match one contact row per account holding that id — which is not a
                 * merge but a fan-out of the order row, reporting one KWD 250.000 commitment
                 * twice. The same predicate the partner label joins in `DimensionRegistry` and
                 * `RenewalSchedule` already carry, for the same reason.
                 */
                fn ($join) => $join->on('supplier.odoo_id', '=', 'purchase_orders.partner_odoo_id')
                    ->on('supplier.odoo_connection_id', '=', 'purchase_orders.odoo_connection_id'),
            )
            ->when($matching !== null, fn (Builder $q) => $q->whereIn('supplier.identity', $matching ?? []));
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, Metric>
     */
    private function committedBySupplier(MetricContext $context, array $companyIds, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';

        $rows = $this->orderQuery($companyIds)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive())
            ->joinSub(
                $this->partners->contacts($companyIds),
                'supplier',
                // The account as well as the id — see `candidateQuery()`.
                fn ($join) => $join->on('supplier.odoo_id', '=', 'purchase_orders.partner_odoo_id')
                    ->on('supplier.odoo_connection_id', '=', 'purchase_orders.odoo_connection_id'),
            )
            ->when($only !== null, fn (Builder $q) => $q->whereIn('supplier.identity', $only ?? []));

        return $this->aggregator->sumByKey(
            $rows,
            'supplier.identity',
            'purchase_orders.'.$amount,
            'purchase_orders.currency_code',
            BusinessTime::localDate('purchase_orders.date_order'),
            $context->reportingCurrency,
            'purchase_orders.company_id',
            'purchase_orders.odoo_connection_id',
        );
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, Metric>
     */
    private function openPayableBySupplier(MetricContext $context, array $companyIds, ?CounterpartyKey $identity = null, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }

        $rows = $this->openBillQuery($companyIds)
            ->when($identity !== null, fn (Builder $q) => $q->whereRaw(self::INVOICE_IDENTITY.' = ?', [(string) $identity]))
            ->when($only !== null, fn (Builder $q) => $q->whereIn(DB::raw(self::INVOICE_IDENTITY), $only ?? []));

        return $this->aggregator->sumByKey(
            $rows,
            self::INVOICE_IDENTITY,
            '-amount_residual_signed',
            // `company_currency_code`, because the amount being summed is the signed residual
            // and Odoo signs it into the company's books, not the document's.
            'company_currency_code',
            'invoice_date',
            $context->reportingCurrency,
        );
    }

    /**
     * Payable split by how overdue it is, as of today.
     *
     * @return array<string, Metric>
     */
    private function aging(MetricContext $context, array $companyIds, CounterpartyKey $identity): array
    {
        $today = BusinessTime::today();

        $buckets = [
            'current' => [null, 0],
            'overdue_1_30' => [1, 30],
            'overdue_31_60' => [31, 60],
            'overdue_61_90' => [61, 90],
            'overdue_90_plus' => [91, null],
        ];

        $out = [];

        foreach ($buckets as $key => [$from, $to]) {
            $query = $this->openBillQuery($companyIds)->whereRaw(self::INVOICE_IDENTITY.' = ?', [(string) $identity]);

            if ($key === 'current') {
                // No due date is treated as not yet due. Odoo leaves it empty on a bill with
                // no payment term, which means due on receipt in practice — but calling it
                // overdue on the day it arrived would overstate what the company is late on.
                $query->where(fn (Builder $q) => $q
                    ->whereNull('invoice_date_due')
                    ->orWhere('invoice_date_due', '>=', $today->toDateString()));
            } else {
                $query->whereNotNull('invoice_date_due')
                    ->where('invoice_date_due', '<=', $today->subDays($from)->toDateString());

                if ($to !== null) {
                    $query->where('invoice_date_due', '>', $today->subDays($to + 1)->toDateString());
                }
            }

            $out[$key] = $this->aggregator->sum(
                $query,
                '-amount_residual_signed',
                'company_currency_code',
                // The rate on the day the bill was raised, not today's. Re-pricing an old
                // debt at today's rate would make the ageing move when no money did.
                'invoice_date',
                $context->reportingCurrency,
            );
        }

        return $out;
    }

    /** @return array{orders: int, first_order: ?string, last_order: ?string} */
    private function activity(array $companyIds, CounterpartyKey $identity): array
    {
        $row = $this->orderQuery($companyIds, $identity)
            ->selectRaw(
                'COUNT(*) as orders, MIN('.BusinessTime::localDate('date_order').') as first_order, '
                .'MAX('.BusinessTime::localDate('date_order').') as last_order'
            )
            ->first();

        return [
            'orders' => (int) ($row->orders ?? 0),
            'first_order' => $row?->first_order ? CarbonImmutable::parse($row->first_order)->toIso8601String() : null,
            'last_order' => $row?->last_order ? CarbonImmutable::parse($row->last_order)->toIso8601String() : null,
        ];
    }

    /**
     * Purchase orders in scope, optionally for one supplier.
     *
     * Only `purchase` and `done`, through the model's own definition. Draft, sent and
     * cancelled orders are not commitments: a figure headed "committed" that included a
     * cancelled order would be money the company never agreed to spend.
     *
     * @return Builder<PurchaseOrder>
     */
    private function orderQuery(array $companyIds, ?CounterpartyKey $identity = null): Builder
    {
        return PurchaseOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companyIds)
            ->eligible()
            ->when($identity !== null, fn (Builder $q) => $q
                // The account as well as the contact ids. `contactsUnder()` returns Odoo ids, and
                // an Odoo id names a contact only inside one account — without this predicate the
                // other account's documents at the same partner ids land on this page.
                ->where('odoo_connection_id', $identity?->connectionId)
                ->whereIn('partner_odoo_id', $this->partners->contactsUnder($identity, $companyIds)));
    }

    /** @return Builder<Invoice> */
    private function billQuery(array $companyIds, ?CounterpartyKey $identity = null): Builder
    {
        return Invoice::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companyIds)
            // Vendor documents only, via the model's own definition of what that means. A
            // customer invoice carries the same partner when a company both buys from and
            // sells to one counterparty, and counting it here would net a sale against a
            // purchase.
            ->supplierDocuments()
            ->posted()
            ->when($identity !== null, fn (Builder $q) => $q->whereRaw(self::INVOICE_IDENTITY.' = ?', [(string) $identity]));
    }

    /** @return Builder<Invoice> */
    private function openBillQuery(array $companyIds): Builder
    {
        return $this->billQuery($companyIds)->where('amount_residual', '!=', 0);
    }

    /**
     * One supplier's outbound payments.
     *
     * The model's own scope, not a filter rewritten here: it already excludes internal
     * transfers and knows which `state` values Odoo 19 settles a payment into. `payments`
     * has no commercial partner column, so the identity is applied as its set of contacts.
     *
     * @return Builder<Payment>
     */
    private function paymentQuery(array $companyIds, ?CounterpartyKey $identity = null): Builder
    {
        return Payment::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companyIds)
            ->supplierPayments()
            ->when($identity !== null, fn (Builder $q) => $q
                // The account as well as the contact ids. `contactsUnder()` returns Odoo ids, and
                // an Odoo id names a contact only inside one account — without this predicate the
                // other account's documents at the same partner ids land on this page.
                ->where('odoo_connection_id', $identity?->connectionId)
                ->whereIn('partner_odoo_id', $this->partners->contactsUnder($identity, $companyIds)));
    }
}
