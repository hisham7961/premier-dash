<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\SalesOrder;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The customer list and the customer profile.
 *
 * A customer is a COMMERCIAL partner, not a contact row. Odoo keeps a hospital's purchasing
 * office, its three delivery addresses and its accounts department as four `res.partner`
 * records under one commercial parent; an owner asking "who are my biggest customers" means
 * the hospital. Everything here groups on `COALESCE(commercial_partner_odoo_id, odoo_id)`,
 * which also makes a contact that exists in both companies read as one customer with two
 * companies' trade behind it rather than as two customers.
 *
 * Every money figure is folded through {@see MoneyAggregator}, so a customer who buys in AED
 * from one company and KWD from another has one honest total — or an explicitly unavailable
 * one when a rate for some day is missing. There is no partial total.
 *
 * Cost note. Sorting by name, order count or last order is resolved entirely in SQL, so the
 * list costs one aggregate query plus the metrics for the twenty-five customers on the page,
 * whatever the size of the customer base. Sorting by revenue or by open balance cannot be:
 * a customer trading in two currencies has no total until both legs are converted at the
 * rate for their own dates, and a conversion can legitimately fail, so the folding happens in
 * PHP over every customer that traded in the window. That path is bounded by the number of
 * (identity, currency, day, company) groups in the range. It is the honest cost of refusing to
 * add dinars to dirhams.
 */
class CustomerDirectory
{
    /** The expression that identifies one customer across contacts and companies. */
    private const IDENTITY = 'COALESCE(commercial_partner_odoo_id, partner_odoo_id)';

    private const PARTNER_IDENTITY = 'COALESCE(commercial_partner_odoo_id, odoo_id)';

    /** How many contact rows one search term may match before it stops being a search. */
    private const SEARCH_LIMIT = 5000;

    /** @var array<int, list<int>> contacts under one commercial identity, memoised per request */
    private array $contacts = [];

    public function __construct(private readonly MoneyAggregator $aggregator) {}

    /**
     * Customers that traded in the window, richest first by default.
     *
     * @param  array{search?: ?string, sort?: string, direction?: string, company_id?: ?int}  $options
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function list(MetricContext $context, array $options = [], int $page = 1, int $perPage = 25): array
    {
        if (! $context->hasCompanies() || ! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return ['rows' => [], 'total' => 0];
        }

        $companyIds = $this->companyIds($context, $options['company_id'] ?? null);

        if ($companyIds === []) {
            return ['rows' => [], 'total' => 0];
        }

        $sort = mb_strtolower((string) ($options['sort'] ?? 'revenue'));
        $descending = mb_strtolower((string) ($options['direction'] ?? 'desc')) !== 'asc';
        $search = trim((string) ($options['search'] ?? ''));

        // A search narrows to the identities whose contact rows match. Done once, in SQL,
        // rather than by building every customer and discarding most of them.
        $matching = $search === '' ? null : $this->matchingIdentities($companyIds, $search);

        if ($matching === []) {
            return ['rows' => [], 'total' => 0];
        }

        $offset = max(0, ($page - 1) * $perPage);

        // Name, order count and last order are properties of rows the database already holds,
        // so the page is cut in SQL. Revenue and balance are not: see the note on this class.
        if (in_array($sort, ['name', 'orders', 'last_order'], true)) {
            $candidates = $this->candidates($context, $companyIds, $matching, $sort, $descending, $perPage, $offset);
            $total = $this->candidateCount($context, $companyIds, $matching);
            $identities = array_keys($candidates);

            return [
                'rows' => $this->decorate($context, $companyIds, $identities, $candidates),
                'total' => $total,
            ];
        }

        $candidates = $this->candidates($context, $companyIds, $matching, $sort, $descending);
        $identities = array_keys($candidates);

        $revenue = $this->revenueByCustomer($context, $companyIds, $identities);
        $balances = $context->can(Permissions::FINANCE_VIEW_RECEIVABLES)
            ? $this->openReceivableByCustomer($context, $companyIds, only: $identities)
            : [];

        $ranked = [];

        foreach ($identities as $identity) {
            $ranked[] = [
                'identity' => $identity,
                'metric' => $sort === 'balance'
                    ? ($balances[$identity] ?? Metric::ok(BigDecimal::zero()))
                    : ($revenue[$identity] ?? Metric::ok(BigDecimal::zero())),
            ];
        }

        usort($ranked, static fn (array $a, array $b): int => $descending
            ? self::compareMetric($b['metric'], $a['metric'])
            : self::compareMetric($a['metric'], $b['metric']));

        $pageIdentities = array_column(array_slice($ranked, $offset, $perPage), 'identity');

        return [
            'rows' => $this->decorate($context, $companyIds, $pageIdentities, $candidates, $revenue, $balances),
            'total' => count($identities),
        ];
    }

    /**
     * Fill in one page of customers: the contact details, the money, the activity.
     *
     * Only the identities on the page are passed here, so the profile and money queries are
     * bounded by the page size rather than by the customer base.
     *
     * @param  list<int>  $identities
     * @param  array<int, array{name: string, orders: int, first_order: ?string, last_order: ?string}>  $candidates
     * @param  array<int, Metric>  $revenue
     * @param  array<int, Metric>  $balances
     * @return list<array<string, mixed>>
     */
    private function decorate(
        MetricContext $context,
        array $companyIds,
        array $identities,
        array $candidates,
        array $revenue = [],
        array $balances = [],
    ): array {
        if ($identities === []) {
            return [];
        }

        $canSeeReceivables = $context->can(Permissions::FINANCE_VIEW_RECEIVABLES);

        $revenue = $revenue !== [] ? $revenue : $this->revenueByCustomer($context, $companyIds, $identities);

        if ($balances === [] && $canSeeReceivables) {
            $balances = $this->openReceivableByCustomer($context, $companyIds, only: $identities);
        }

        $profiles = $this->profilesFor($identities, $companyIds, null);
        $rows = [];

        foreach ($identities as $identity) {
            $profile = $profiles[$identity] ?? null;
            $candidate = $candidates[$identity] ?? null;

            // The candidate query joins the partner mirror, so an identity with no contact
            // row is not a candidate in the first place. This guards the money path, where
            // the profile is read separately.
            if ($profile === null) {
                continue;
            }

            $rows[] = [
                'id' => $identity,
                'name' => $profile['name'],
                'is_company' => $profile['is_company'],
                'email' => $profile['email'],
                'phone' => $profile['phone'],
                'city' => $profile['city'],
                'country' => $profile['country_name'],
                'company_ids' => $profile['company_ids'],
                'revenue' => $revenue[$identity] ?? Metric::ok(BigDecimal::zero()),
                'orders' => $candidate['orders'] ?? 0,
                'first_order_at' => $candidate['first_order'] ?? null,
                'last_order_at' => $candidate['last_order'] ?? null,
                'open_balance' => $canSeeReceivables
                    ? ($balances[$identity] ?? Metric::ok(BigDecimal::zero()))
                    : Metric::unavailable(Unavailable::NOT_PERMITTED),
            ];
        }

        return $rows;
    }

    /**
     * The customers that traded in the window, with the aggregates SQL can answer on its own.
     *
     * Joined to one display row per identity — the company record where there is one,
     * otherwise the earliest contact — so that a customer kept in Odoo as a purchasing
     * office plus three delivery addresses is one row here, named after the office.
     *
     * @param  list<int>|null  $matching  identities a search term narrowed to, or null
     * @return array<int, array{name: string, orders: int, first_order: ?string, last_order: ?string}>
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
                $this->identityOf('sales_orders').' as identity, customer.display_name as display_name, '
                .'COUNT(*) as orders, MIN('.BusinessTime::localDate('date_order').') as first_order, MAX('.BusinessTime::localDate('date_order').') as last_order'
            )
            ->groupByRaw($this->identityOf('sales_orders').', customer.display_name');

        $query = match ($sort) {
            'name' => $query->orderByRaw('customer.display_name '.$direction),
            'orders' => $query->orderByRaw('COUNT(*) '.$direction),
            'last_order' => $query->orderByRaw('MAX('.BusinessTime::localDate('date_order').') '.$direction),
            // The money sorts are ranked in PHP; this ordering only makes paging stable.
            default => $query->orderByRaw($this->identityOf('sales_orders').' asc'),
        };

        // A stable tie-break. Without it two customers with the same name or the same order
        // count can swap places between pages, so one is shown twice and another never.
        $query->orderByRaw($this->identityOf('sales_orders').' asc');

        if ($limit !== null) {
            $query->limit($limit)->offset($offset);
        }

        $out = [];

        foreach ($query->get() as $row) {
            $out[(int) $row->identity] = [
                'name' => (string) $row->display_name,
                'orders' => (int) $row->orders,
                'first_order' => $row->first_order ? CarbonImmutable::parse($row->first_order)->toIso8601String() : null,
                'last_order' => $row->last_order ? CarbonImmutable::parse($row->last_order)->toIso8601String() : null,
            ];
        }

        return $out;
    }

    /** @param  list<int>|null  $matching */
    private function candidateCount(MetricContext $context, array $companyIds, ?array $matching): int
    {
        return (int) $this->candidateQuery($context, $companyIds, $matching)
            ->distinct()
            ->count(DB::raw($this->identityOf('sales_orders')));
    }

    /**
     * @param  list<int>|null  $matching
     * @return Builder<SalesOrder>
     */
    private function candidateQuery(MetricContext $context, array $companyIds, ?array $matching): Builder
    {
        $heads = DB::table('partners')
            ->selectRaw(
                'DISTINCT ON ('.self::PARTNER_IDENTITY.') '.self::PARTNER_IDENTITY." as identity, COALESCE(NULLIF(display_name, ''), name) as display_name"
            )
            // A shared contact carries company_id NULL and belongs to every company.
            ->where(function ($q) use ($companyIds): void {
                $q->whereIn('company_id', $companyIds)->orWhereNull('company_id');
            })
            ->orderByRaw(self::PARTNER_IDENTITY)
            ->orderByRaw('is_company desc')
            ->orderBy('id');

        return $this->orderQuery($companyIds)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive())
            ->joinSub($heads, 'customer', fn ($join) => $join->on(
                'customer.identity',
                '=',
                DB::raw($this->identityOf('sales_orders')),
            ))
            ->when(
                $matching !== null,
                fn (Builder $q) => $q->whereIn(DB::raw($this->identityOf('sales_orders')), $matching ?? []),
            );
    }

    /**
     * Identities whose contact rows match a search term.
     *
     * @return list<int>
     */
    private function matchingIdentities(array $companyIds, string $search): array
    {
        return Partner::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where(function (Builder $q) use ($companyIds): void {
                $q->whereIn('company_id', $companyIds)->orWhereNull('company_id');
            })
            ->search($search)
            ->distinct()
            ->limit(self::SEARCH_LIMIT)
            ->pluck(DB::raw(self::PARTNER_IDENTITY.' as identity'))
            ->map(static fn ($value): int => (int) $value)
            ->unique()
            ->values()
            ->all();
    }

    /** The identity expression, qualified, for use where a join makes the columns ambiguous. */
    private function identityOf(string $table): string
    {
        return "COALESCE({$table}.commercial_partner_odoo_id, {$table}.partner_odoo_id)";
    }

    /**
     * One customer, in full. Returns null when the identity has no trade inside the caller's
     * companies — which is also the answer for an identity that exists only in a company the
     * caller cannot see, so probing for one is indistinguishable from asking for a stranger.
     *
     * @return array<string, mixed>|null
     */
    public function profile(MetricContext $context, int $identity): ?array
    {
        if (! $context->hasCompanies() || ! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return null;
        }

        $companyIds = $context->companyIds;
        $profiles = $this->profilesFor([$identity], $companyIds, null);
        $profile = $profiles[$identity] ?? null;

        if ($profile === null) {
            return null;
        }

        $lifetimeOrders = $this->orderQuery($companyIds)
            ->whereRaw(self::IDENTITY.' = ?', [$identity]);

        $windowOrders = (clone $lifetimeOrders)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive());

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';

        $activity = $this->activityByCustomer($context, $companyIds, $identity, allTime: true);
        $canSeeReceivables = $context->can(Permissions::FINANCE_VIEW_RECEIVABLES);

        return [
            'id' => $identity,
            ...$profile,
            'lifetime' => [
                'revenue' => $this->aggregator->sum($lifetimeOrders, $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
                'orders' => $activity[$identity]['orders'] ?? 0,
                'first_order_at' => $activity[$identity]['first_order'] ?? null,
                'last_order_at' => $activity[$identity]['last_order'] ?? null,
            ],
            'window' => [
                'range' => $context->range,
                'revenue' => $this->aggregator->sum($windowOrders, $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
                'invoiced' => $this->aggregator->sum(
                    $this->invoiceQuery($companyIds)
                        ->whereRaw(self::IDENTITY.' = ?', [$identity])
                        ->where('invoice_date', '>=', $context->range->startDate())
                        ->where('invoice_date', '<=', $context->range->endDate()),
                    'amount_total_signed',
                    'currency_code',
                    'invoice_date',
                    $context->reportingCurrency,
                ),
                'collected' => $this->aggregator->sum(
                    $this->paymentsFor($companyIds, $identity)
                        ->where('date', '>=', $context->range->startDate())
                        ->where('date', '<=', $context->range->endDate()),
                    'amount',
                    'currency_code',
                    'date',
                    $context->reportingCurrency,
                ),
            ],
            'open_balance' => $canSeeReceivables
                ? ($this->openReceivableByCustomer($context, $companyIds, $identity)[$identity] ?? Metric::ok(BigDecimal::zero()))
                : Metric::unavailable(Unavailable::NOT_PERMITTED),
            'aging' => $canSeeReceivables
                ? $this->aging($context, $companyIds, $identity)
                : null,
        ];
    }

    /**
     * Recent documents for one customer, for the profile's three tabs.
     *
     * @return array{orders: Collection<int, SalesOrder>, invoices: Collection<int, Invoice>, payments: Collection<int, Payment>}
     */
    public function recentDocuments(MetricContext $context, int $identity, int $limit = 10): array
    {
        $companyIds = $context->companyIds;

        return [
            'orders' => $this->orderQuery($companyIds)
                ->whereRaw(self::IDENTITY.' = ?', [$identity])
                ->orderByDesc('date_order')->orderByDesc('id')->limit($limit)->get(),
            'invoices' => $this->invoiceQuery($companyIds)
                ->whereRaw(self::IDENTITY.' = ?', [$identity])
                ->orderByDesc('invoice_date')->orderByDesc('id')->limit($limit)->get(),
            'payments' => $context->can(Permissions::FINANCE_VIEW_RECEIVABLES)
                ? $this->paymentsFor($companyIds, $identity)
                    ->orderByDesc('date')->orderByDesc('id')->limit($limit)->get()
                : new Collection,
        ];
    }

    /**
     * Receivable split by how overdue it is, as of today.
     *
     * @return array<string, Metric>
     */
    private function aging(MetricContext $context, array $companyIds, int $identity): array
    {
        $today = CarbonImmutable::now(config('premier.business_timezone', 'Asia/Kuwait'))->startOfDay();

        $buckets = [
            'current' => [null, 0],
            'overdue_1_30' => [1, 30],
            'overdue_31_60' => [31, 60],
            'overdue_61_90' => [61, 90],
            'overdue_90_plus' => [91, null],
        ];

        $out = [];

        foreach ($buckets as $key => [$from, $to]) {
            $query = $this->openInvoiceQuery($companyIds)->whereRaw(self::IDENTITY.' = ?', [$identity]);

            if ($key === 'current') {
                // No due date is treated as not yet due. Odoo leaves it empty on an invoice
                // with no payment term, which means due on receipt in practice — but calling
                // it overdue on the day it is issued would overstate the aging.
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
                'amount_residual_signed',
                'currency_code',
                // The rate on the day the debt was raised, not today's. Re-pricing an old
                // debt at today's rate would make the aging move when no money did.
                'invoice_date',
                $context->reportingCurrency,
            );
        }

        return $out;
    }

    /**
     * @param  list<int>|null  $only  restrict to these identities, e.g. the ones on the page
     * @return array<int, Metric>
     */
    private function revenueByCustomer(MetricContext $context, array $companyIds, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';

        $rows = $this->orderQuery($companyIds)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive())
            ->when($only !== null, fn (Builder $q) => $q->whereIn(DB::raw(self::IDENTITY), $only ?? []))
            ->selectRaw(self::IDENTITY.' as identity, currency_code as agg_currency, '.BusinessTime::localDate('date_order').' as agg_date, company_id as agg_company, SUM('.$amount.') as agg_amount, COUNT(*) as agg_count')
            ->groupBy('identity', 'agg_currency', 'agg_date', 'agg_company')
            ->get()
            ->groupBy('identity');

        $out = [];

        foreach ($rows as $identity => $group) {
            $out[(int) $identity] = $this->aggregator->fold($group, $context->reportingCurrency);
        }

        return $out;
    }

    /** @return array<int, Metric> */
    private function openReceivableByCustomer(MetricContext $context, array $companyIds, ?int $identity = null, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }

        $rows = $this->openInvoiceQuery($companyIds)
            ->when($identity !== null, fn (Builder $q) => $q->whereRaw(self::IDENTITY.' = ?', [$identity]))
            ->when($only !== null, fn (Builder $q) => $q->whereIn(DB::raw(self::IDENTITY), $only ?? []))
            ->selectRaw(self::IDENTITY.' as identity, currency_code as agg_currency, invoice_date::date as agg_date, company_id as agg_company, SUM(amount_residual_signed) as agg_amount, COUNT(*) as agg_count')
            ->groupBy('identity', 'agg_currency', 'agg_date', 'agg_company')
            ->get()
            ->groupBy('identity');

        $out = [];

        foreach ($rows as $key => $group) {
            $out[(int) $key] = $this->aggregator->fold($group, $context->reportingCurrency);
        }

        return $out;
    }

    /**
     * Order counts and first/last dates. Counts are over the window unless allTime is set,
     * because "orders" beside a date range means orders in that range.
     *
     * @return array<int, array{orders: int, first_order: ?string, last_order: ?string}>
     */
    private function activityByCustomer(MetricContext $context, array $companyIds, ?int $identity = null, bool $allTime = false): array
    {
        $query = $this->orderQuery($companyIds)
            ->when($identity !== null, fn (Builder $q) => $q->whereRaw(self::IDENTITY.' = ?', [$identity]))
            ->when(! $allTime, fn (Builder $q) => $q
                ->where('date_order', '>=', $context->range->utcStart())
                ->where('date_order', '<', $context->range->utcEndExclusive()));

        return $query
            ->selectRaw(self::IDENTITY.' as identity, COUNT(*) as orders, MIN('.BusinessTime::localDate('date_order').') as first_order, MAX('.BusinessTime::localDate('date_order').') as last_order')
            ->groupBy('identity')
            ->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->identity => [
                'orders' => (int) $row->orders,
                'first_order' => $row->first_order ? CarbonImmutable::parse($row->first_order)->toIso8601String() : null,
                'last_order' => $row->last_order ? CarbonImmutable::parse($row->last_order)->toIso8601String() : null,
            ]])
            ->all();
    }

    /**
     * The identity's display record, assembled from however many contact rows it has.
     *
     * @param  list<int>  $identities
     * @return array<int, array<string, mixed>>
     */
    private function profilesFor(array $identities, array $companyIds, ?string $search): array
    {
        if ($identities === []) {
            return [];
        }

        $rows = Partner::query()
            ->withoutGlobalScope(CompanyScope::class)
            // A shared contact carries company_id NULL and belongs to every company.
            ->where(fn (Builder $q) => $q->whereIn('company_id', $companyIds)->orWhereNull('company_id'))
            ->whereRaw(self::PARTNER_IDENTITY.' IN ('.implode(',', array_fill(0, count($identities), '?')).')', $identities)
            ->search($search)
            ->selectRaw(self::PARTNER_IDENTITY.' as identity, partners.*')
            ->orderByDesc('is_company')
            ->orderBy('id')
            ->get()
            ->groupBy('identity');

        $out = [];

        foreach ($rows as $identity => $group) {
            // The company record is the customer's name where one exists; otherwise the
            // earliest contact. Taking any row at random would rename the customer whenever
            // a new delivery address syncs first.
            $head = $group->first();

            $out[(int) $identity] = [
                'name' => (string) ($head->display_name ?: $head->name),
                'is_company' => (bool) $head->is_company,
                'email' => $group->firstWhere('email', '!=', null)?->email,
                'phone' => $group->firstWhere('phone', '!=', null)?->phone
                    ?? $group->firstWhere('mobile', '!=', null)?->mobile,
                'city' => $head->city,
                'country_name' => $head->country_name,
                'vat' => $head->vat,
                'contacts' => $group->count(),
                'company_ids' => $group->pluck('company_id')->filter()->unique()->values()->all(),
            ];
        }

        return $out;
    }

    private static function compareMetric(Metric $a, Metric $b): int
    {
        $left = $a->state === Metric::UNAVAILABLE ? null : $a->decimal();
        $right = $b->state === Metric::UNAVAILABLE ? null : $b->decimal();

        if ($left === null && $right === null) {
            return 0;
        }

        if ($left === null) {
            return -1;
        }

        if ($right === null) {
            return 1;
        }

        return BigDecimal::of($left)->compareTo(BigDecimal::of($right));
    }

    /** @return list<int> */
    private function companyIds(MetricContext $context, ?int $requested): array
    {
        if ($requested === null) {
            return $context->companyIds;
        }

        // Narrowing only. A company outside the resolved scope yields an empty set, never
        // an error that would confirm the company exists.
        return in_array($requested, $context->companyIds, true) ? [$requested] : [];
    }

    /** @return Builder<SalesOrder> */
    private function orderQuery(array $companyIds): Builder
    {
        return SalesOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companyIds)
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES);
    }

    /** @return Builder<Invoice> */
    private function invoiceQuery(array $companyIds): Builder
    {
        return Invoice::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companyIds)
            // Customer documents only, via the model's own definition of what that means.
            // A vendor bill carries the same partner when a company both buys from and sells
            // to one counterparty, and counting it here would net a purchase against a sale.
            ->customerDocuments()
            ->posted();
    }

    /** @return Builder<Invoice> */
    private function openInvoiceQuery(array $companyIds): Builder
    {
        return $this->invoiceQuery($companyIds)->where('amount_residual', '!=', 0);
    }

    /**
     * One customer's payments.
     *
     * `payments` has no commercial partner column — Odoo's account.payment does not carry
     * one — so the identity cannot be applied to it the way it is applied to orders and
     * invoices. Doing so was a guaranteed 500: PostgreSQL has no such column and said so.
     * The identity is resolved through the partner mirror instead, which is also more
     * correct than a denormalised copy would be: a contact moved under a different
     * commercial parent in Odoo follows its parent here on the next sync, with no column to
     * backfill.
     *
     * @return Builder<Payment>
     */
    private function paymentsFor(array $companyIds, int $identity): Builder
    {
        return $this->paymentQuery($companyIds)
            ->whereIn('partner_odoo_id', $this->contactsUnder($identity));
    }

    /**
     * Every contact Odoo keeps under one commercial identity, by Odoo id.
     *
     * The identity itself is always included: a payment can name a partner whose row has not
     * been mirrored yet, and leaving it out would silently understate collections.
     *
     * @return list<int>
     */
    private function contactsUnder(int $identity): array
    {
        if (array_key_exists($identity, $this->contacts)) {
            return $this->contacts[$identity];
        }

        $ids = Partner::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereRaw(self::PARTNER_IDENTITY.' = ?', [$identity])
            ->pluck('odoo_id')
            ->map(static fn ($value): int => (int) $value)
            ->all();

        return $this->contacts[$identity] = array_values(array_unique([$identity, ...$ids]));
    }

    /** @return Builder<Payment> */
    private function paymentQuery(array $companyIds): Builder
    {
        // The model's own scope, not a filter rewritten here: it already excludes internal
        // transfers and knows which `state` values Odoo 19 settles a payment into
        // (`paid` and `in_process`, where older versions said `posted`). Restating that
        // filter is how two places end up disagreeing about what a collection is.
        return Payment::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companyIds)
            ->collections();
    }
}
