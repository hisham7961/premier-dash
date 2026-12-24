<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Money\Money;
use App\Models\Invoice;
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
 * whatever the size of the customer base. Sorting by revenue or by open balance has to rank
 * every customer that traded in the window before a page can be cut, because the richest
 * customer is not findable from a page.
 *
 * What that costs depends on whether anything needs converting, and it did not used to. A
 * customer trading in two currencies has no total until both legs are converted at the rate
 * for their own dates, and a conversion can legitimately fail, so that case is grouped by
 * (identity, currency, day, company) and folded in PHP — the honest cost of refusing to add
 * dinars to dirhams. But a scope holding nothing but the reporting currency has no rate to
 * look up and never had: it now sums one row per customer in the database, as the name sort
 * does. The default list of a single-company dinar business was paying the two-currency price
 * for a question with one currency in it. See `moneyByIdentity`.
 */
class CustomerDirectory
{
    /**
     * The expression that identifies one customer across contacts and companies — and across
     * neither more nor fewer Odoo accounts than one.
     *
     * The pair `(odoo_connection_id, COALESCE(commercial_partner_odoo_id, partner_odoo_id))`,
     * rendered as the token {@see CounterpartyKey} parses back out of `/customers/{customer}`.
     * Keyed on the commercial id alone this list returned ONE row for two unrelated businesses
     * that happened to share a partner id — which, Odoo numbering every database from 1, is every
     * partner once a second account is connected. The row carried whichever account's name sorted
     * first and both accounts' money behind it: KWD 1,350.000 of open balance that was one
     * business's 900 and another's 450.
     *
     * Unqualified, because every query it is used in reads one document table with no join that
     * also carries these columns. Where there is such a join — `candidateQuery` brings in
     * `heads()` — the qualified {@see PartnerIdentity::identityOnDocument()} is used instead.
     */
    private const IDENTITY = "odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || COALESCE(commercial_partner_odoo_id, partner_odoo_id)";

    /**
     * Which customers the list is about.
     *
     *  - all: every authorised customer the mirror knows — a commercial partner Odoo ranks as
     *    a customer, or one with a confirmed order or a posted customer invoice in the
     *    caller's companies, whether or not they traded in the selected period.
     *  - active: a confirmed order or a posted customer invoice inside the period.
     *  - with_orders: a confirmed order inside the period (the list's original meaning).
     *  - with_invoices: a posted customer invoice or credit note, ever.
     *  - outstanding: a posted customer document with an open balance.
     *  - dormant: traded before, but nothing inside the period.
     *  - suppliers: a partner Odoo ranks as a supplier, or one with a purchase order or a
     *    vendor bill in the caller's companies.
     */
    public const VIEWS = ['all', 'active', 'with_orders', 'with_invoices', 'outstanding', 'dormant', 'suppliers'];

    /** Up to how many customers a question about money names them one by one. */
    private const NAMED_BACK = 500;

    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly PartnerIdentity $partners,
    ) {}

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

        $companyIds = PartnerIdentity::narrow($context, $options['company_id'] ?? null);

        if ($companyIds === []) {
            return ['rows' => [], 'total' => 0];
        }

        $sort = mb_strtolower((string) ($options['sort'] ?? 'revenue'));
        $descending = mb_strtolower((string) ($options['direction'] ?? 'desc')) !== 'asc';
        $search = trim((string) ($options['search'] ?? ''));

        // A search narrows to the identities whose contact rows match. Done once, in SQL,
        // rather than by building every customer and discarding most of them.
        $matching = $search === '' ? null : $this->partners->matching($companyIds, $search);

        if ($matching === []) {
            return ['rows' => [], 'total' => 0];
        }

        $offset = max(0, ($page - 1) * $perPage);
        $view = in_array($options['view'] ?? 'all', self::VIEWS, true) ? ($options['view'] ?? 'all') : 'all';

        if ($view !== 'with_orders') {
            return $this->listView($context, $companyIds, $matching, $view, $sort, $descending, $page, $perPage);
        }

        // Name, order count and last order are properties of rows the database already holds,
        // so the page is cut in SQL. Revenue and balance are not: see the note on this class.
        if (in_array($sort, ['name', 'orders', 'last_order'], true)) {
            return $this->rankingPage($context, $companyIds, $matching, $sort, $descending, $page, $perPage);
        }

        $candidates = $this->candidates($context, $companyIds, $matching, $sort, $descending);
        $identities = array_keys($candidates);

        /*
         * The same ceiling the query engine keeps, for the same reason.
         *
         * Sorting by revenue or by balance means converting a figure for every customer who
         * traded in the window, not just the twenty-five on the page — the page cannot be cut in
         * SQL because the value it is cut on does not exist until the conversion is done.
         * `QueryEngine` refuses that fold past `max_fold_rows` and says `RESULT_TOO_LARGE`; this
         * one had no ceiling at all, so a window holding every customer of a large installation
         * would fold without limit and take the request down with it.
         *
         * Refusing outright would leave the owner with no list. So the page is still served,
         * ordered by last order — which the database can sort and page by itself — and the
         * response says which ranking was asked for, which was applied and why. The money on
         * those twenty-five rows is still real: `decorate` folds the page, and a page is
         * bounded.
         */
        if (count($identities) > self::foldCeiling()) {
            $fallback = $this->rankingPage($context, $companyIds, $matching, 'last_order', $descending, $page, $perPage);

            return [
                ...$fallback,
                'ranking' => [
                    'requested' => $sort,
                    'applied' => 'last_order',
                    'reason' => Unavailable::RESULT_TOO_LARGE,
                    'candidates' => count($identities),
                    'ceiling' => self::foldCeiling(),
                ],
            ];
        }

        // Only the metric being ranked on has to be built for every customer in the window;
        // the other one is a column on twenty-five rows, and `decorate` builds it for exactly
        // those. Building both over the whole window doubled the cost of the default list for
        // a figure nobody could see past the first page.
        $byBalance = $sort === 'balance';

        $revenue = $byBalance
            ? []
            : $this->revenueByCustomer($context, $companyIds, $identities);

        $balances = $byBalance && $context->can(Permissions::FINANCE_VIEW_RECEIVABLES)
            ? $this->openReceivableByCustomer($context, $companyIds, only: $identities)
            : [];

        $ranked = [];

        foreach ($identities as $identity) {
            $ranked[] = [
                'identity' => $identity,
                // The value it sorts by, worked out once rather than inside every comparison:
                // a sort over every customer in the window is tens of thousands of comparisons.
                'rank' => PartnerIdentity::rankOf($sort === 'balance'
                    ? ($balances[$identity] ?? Metric::ok(BigDecimal::zero()))
                    : ($revenue[$identity] ?? Metric::ok(BigDecimal::zero()))),
            ];
        }

        usort($ranked, static fn (array $a, array $b): int => $descending
            ? PartnerIdentity::compareRanks($b['rank'], $a['rank'])
            : PartnerIdentity::compareRanks($a['rank'], $b['rank']));

        $pageIdentities = array_column(array_slice($ranked, $offset, $perPage), 'identity');

        return [
            'rows' => $this->decorate($context, $companyIds, $pageIdentities, $candidates, $revenue, $balances),
            'total' => count($identities),
        ];
    }

    /**
     * The list for every view but `with_orders`: the identity set comes from the view, and the
     * order figures beside each row are the period's (zero only when the mirror holds no
     * confirmed order for that customer in the period).
     *
     * @param  list<int>  $companyIds
     * @param  list<string>|null  $matching
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    private function listView(
        MetricContext $context,
        array $companyIds,
        ?array $matching,
        string $view,
        string $sort,
        bool $descending,
        int $page,
        int $perPage,
    ): array {
        $direction = $descending ? 'desc' : 'asc';
        $offset = max(0, ($page - 1) * $perPage);

        $windowOrders = $this->orderQuery($companyIds)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive())
            ->toBase()
            ->selectRaw(self::IDENTITY.' as identity, COUNT(*) as orders')
            ->groupByRaw(self::IDENTITY);

        /*
         * When they first and last ordered is an all-time fact, and the count beside it is the
         * period's.
         *
         * Both used to come from `$windowOrders`. `viewIdentities()` defines `dormant` as the
         * identities that traded before and have NOT ordered or been invoiced inside the window,
         * so every dormant row left-joined to nothing by construction: the "Last order" column
         * was null for the whole view, and the web still offered it as a sortable column, so the
         * click reordered nothing while the arrow said it had. A dormant list exists to answer
         * *when did they last buy*, which is the one thing it could not say.
         *
         * All-time, which is also what `profile()` publishes for the same two fields
         * (`activityByCustomer(allTime: true)`) — so a customer's last-order date no longer
         * depends on which screen it is read from. The count stays the period's, as every
         * view's `scope_note` says in as many words.
         */
        $everOrdered = $this->orderQuery($companyIds)
            ->toBase()
            ->selectRaw(self::IDENTITY.' as identity, MIN('.BusinessTime::localDate('date_order').') as first_order, MAX('.BusinessTime::localDate('date_order').') as last_order')
            ->groupByRaw(self::IDENTITY);

        $base = DB::query()
            ->fromSub($this->viewIdentities($context, $companyIds, $view), 'seg')
            ->joinSub($this->partners->heads($companyIds), 'customer', 'customer.identity', '=', 'seg.identity')
            ->leftJoinSub($windowOrders, 'o', 'o.identity', '=', 'seg.identity')
            ->leftJoinSub($everOrdered, 'e', 'e.identity', '=', 'seg.identity')
            ->when($matching !== null, fn ($q) => $q->whereIn('seg.identity', $matching ?? []));

        $query = (clone $base)->selectRaw('seg.identity as identity, customer.display_name as display_name, COALESCE(o.orders, 0) as orders, e.first_order as first_order, e.last_order as last_order');

        $paged = in_array($sort, ['name', 'orders', 'last_order'], true);

        $query = match ($sort) {
            'name' => $query->orderByRaw('customer.display_name '.$direction),
            'orders' => $query->orderByRaw('COALESCE(o.orders, 0) '.$direction),
            'last_order' => $query->orderByRaw('e.last_order '.$direction.' NULLS LAST'),
            default => $query,
        };
        $query->orderBy('seg.identity');

        if ($paged) {
            $query->limit($perPage)->offset($offset);
        }

        $candidates = [];

        foreach ($query->get() as $row) {
            $candidates[(string) $row->identity] = [
                'name' => (string) $row->display_name,
                'orders' => (int) $row->orders,
                'first_order' => $row->first_order ? CarbonImmutable::parse($row->first_order)->toIso8601String() : null,
                'last_order' => $row->last_order ? CarbonImmutable::parse($row->last_order)->toIso8601String() : null,
            ];
        }

        if ($paged) {
            return [
                'rows' => $this->decorate($context, $companyIds, array_keys($candidates), $candidates),
                'total' => (clone $base)->count(),
            ];
        }

        $total = count($candidates);

        $identities = array_keys($candidates);
        $byBalance = $sort === 'balance';
        // Every customer is priced and only those of the view are looked up: naming thousands of them back
        // to the database costs more than the ones it would leave out.
        $only = count($identities) > self::NAMED_BACK ? null : $identities;
        $revenue = $byBalance ? [] : $this->revenueByCustomer($context, $companyIds, $only);
        $balances = $byBalance && $context->can(Permissions::FINANCE_VIEW_RECEIVABLES)
            ? $this->openReceivableByCustomer($context, $companyIds, only: $only)
            : [];

        $ranked = [];

        foreach ($identities as $identity) {
            $ranked[] = [
                'identity' => $identity,
                'rank' => PartnerIdentity::rankOf($byBalance
                    ? ($balances[$identity] ?? Metric::ok(BigDecimal::zero()))
                    : ($revenue[$identity] ?? Metric::ok(BigDecimal::zero()))),
            ];
        }

        usort($ranked, static fn (array $a, array $b): int => $descending
            ? PartnerIdentity::compareRanks($b['rank'], $a['rank'])
            : PartnerIdentity::compareRanks($a['rank'], $b['rank']));

        $pageIdentities = array_column(array_slice($ranked, $offset, $perPage), 'identity');

        return [
            'rows' => $this->decorate($context, $companyIds, $pageIdentities, $candidates, $revenue, $balances),
            'total' => $total,
        ];
    }

    /**
     * The set of customer identities a view is about, as a one-column subquery.
     *
     * Every source is narrowed to the caller's companies. A contact Odoo shares across
     * companies (no company of its own) is visible to every company in Odoo too, so its
     * customer rank counts here; its TRADE is still only ever read from documents in the
     * caller's companies.
     *
     * @param  list<int>  $companyIds
     */
    private function viewIdentities(MetricContext $context, array $companyIds, string $view): \Illuminate\Database\Query\Builder
    {
        $orders = fn (bool $window) => $this->orderQuery($companyIds)
            ->when($window, fn (Builder $q) => $q
                ->where('date_order', '>=', $context->range->utcStart())
                ->where('date_order', '<', $context->range->utcEndExclusive()))
            ->toBase()
            // Once each before they meet: half a million documents are ten thousand customers.
            ->selectRaw('distinct '.self::IDENTITY.' as identity');

        $invoices = fn (bool $window) => $this->invoiceQuery($companyIds)
            ->when($window, fn (Builder $q) => $q
                ->where('invoice_date', '>=', $context->range->startDate())
                ->where('invoice_date', '<=', $context->range->endDate()))
            ->toBase()
            ->selectRaw('distinct '.self::IDENTITY.' as identity');

        $ranked = fn (string $column) => DB::table('partners')
            ->where(fn ($q) => $q->whereIn('company_id', $companyIds)->orWhereNull('company_id'))
            ->whereNull('removed_at')
            ->where($column, '>', 0)
            ->selectRaw(PartnerIdentity::PARTNER.' as identity');

        $union = match ($view) {
            'active' => $orders(true)->union($invoices(true)),
            'with_invoices' => $invoices(false),
            'outstanding' => $this->openInvoiceQuery($companyIds)->toBase()->selectRaw(self::IDENTITY.' as identity'),
            'dormant' => DB::query()
                ->fromSub($orders(false)->union($invoices(false)), 'traded')
                ->select('identity')
                ->whereNotIn('identity', DB::query()->fromSub($orders(true)->union($invoices(true)), 'recent')->select('identity')),
            'suppliers' => $ranked('supplier_rank')
                ->union(DB::table('purchase_orders')
                    ->whereIn('company_id', $companyIds)
                    ->whereNull('removed_at')
                    ->whereNotNull('partner_odoo_id')
                    /*
                     * `purchase.order` carries no commercial-partner column, so the identity is
                     * resolved through the mirror and falls back to the order's own partner. Both
                     * halves are the pair: `identityOnPartners('p')` qualifies the subquery's
                     * expression so the inner `odoo_connection_id` cannot be read off the outer
                     * `purchase_orders`, and the fallback carries the order's own account rather
                     * than a bare id that would collide with the other account's.
                     */
                    ->selectRaw(
                        'COALESCE((SELECT '.PartnerIdentity::identityOnPartners('p')
                        .' FROM partners p WHERE p.odoo_id = purchase_orders.partner_odoo_id'
                        .' AND p.odoo_connection_id = purchase_orders.odoo_connection_id LIMIT 1), '
                        ."purchase_orders.odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || purchase_orders.partner_odoo_id"
                        .') as identity'
                    ))
                ->union(Invoice::query()
                    ->withoutGlobalScope(CompanyScope::class)
                    ->whereIn('company_id', $companyIds)
                    ->whereIn('move_type', Invoice::SUPPLIER_TYPES)
                    ->posted()
                    ->toBase()
                    ->selectRaw(self::IDENTITY.' as identity')),
            default => $ranked('customer_rank')->union($orders(false))->union($invoices(false)),
        };

        return DB::query()->fromSub($union, 'ids')->select('identity')->whereNotNull('identity')->distinct();
    }

    /**
     * Fill in one page of customers: the contact details, the money, the activity.
     *
     * Only the identities on the page are passed here, so the profile and money queries are
     * bounded by the page size rather than by the customer base.
     *
     * @param  list<string>  $identities
     * @param  array<string, array{name: string, orders: int, first_order: ?string, last_order: ?string}>  $candidates
     * @param  array<string, Metric>  $revenue
     * @param  array<string, Metric>  $balances
     * @return list<array<string, mixed>>
     */
    /**
     * A page ordered by something the database can sort on, cut in SQL.
     *
     * Name, order count and last order are columns of rows the mirror already holds, so the
     * page is twenty-five rows from the start and the money is folded for those alone.
     *
     * @param  list<int>  $companyIds
     * @param  list<string>|null  $matching
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    private function rankingPage(
        MetricContext $context,
        array $companyIds,
        ?array $matching,
        string $sort,
        bool $descending,
        int $page,
        int $perPage,
    ): array {
        $offset = max(0, ($page - 1) * $perPage);
        $candidates = $this->candidates($context, $companyIds, $matching, $sort, $descending, $perPage, $offset);

        return [
            'rows' => $this->decorate($context, $companyIds, array_keys($candidates), $candidates),
            'total' => $this->candidateCount($context, $companyIds, $matching),
        ];
    }

    /**
     * How many customers may be folded before the ranking is refused.
     *
     * Deliberately the engine's own number, read from the same setting, because two ceilings
     * for one decision is two numbers to keep in step.
     */
    private static function foldCeiling(): int
    {
        $configured = config('premier.analytics.max_fold_rows');

        return is_int($configured) && $configured > 0 ? $configured : AnalyticsQuery::MAX_FOLD_ROWS;
    }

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

        $profiles = $this->partners->profilesFor($identities, $companyIds);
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
                'is_customer' => $profile['is_customer'] ?? null,
                'is_supplier' => $profile['is_supplier'] ?? null,
                // A nought is money, and carries its currency.
                //
                // These three fallbacks used to be `Metric::ok(BigDecimal::zero())`, which
                // `Metric::jsonSerialize()` writes with no `currency` and no `decimals` —
                // because it attaches those for a `Money` and not for a bare decimal. So the
                // one tile a customer with nothing outstanding sees was the one tile with no
                // currency code, and the two clients then disagreed about its precision: the
                // web fell back to two places, the handset to three. 0.00 and 0.000 for the
                // same figure, on the same account, in the same currency.
                'revenue' => $revenue[$identity] ?? Metric::ok(Money::of('0', $context->reportingCurrency)),
                'orders' => $candidate['orders'] ?? 0,
                'first_order_at' => $candidate['first_order'] ?? null,
                'last_order_at' => $candidate['last_order'] ?? null,
                'open_balance' => $canSeeReceivables
                    ? ($balances[$identity] ?? Metric::ok(Money::of('0', $context->reportingCurrency)))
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
     * @param  list<string>|null  $matching  identities a search term narrowed to, or null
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
                PartnerIdentity::identityOnDocument('sales_orders').' as identity, customer.display_name as display_name, '
                .'COUNT(*) as orders, MIN('.BusinessTime::localDate('date_order').') as first_order, MAX('.BusinessTime::localDate('date_order').') as last_order'
            )
            ->groupByRaw(PartnerIdentity::identityOnDocument('sales_orders').', customer.display_name');

        $query = match ($sort) {
            'name' => $query->orderByRaw('customer.display_name '.$direction),
            'orders' => $query->orderByRaw('COUNT(*) '.$direction),
            'last_order' => $query->orderByRaw('MAX('.BusinessTime::localDate('date_order').') '.$direction),
            // The money sorts are ranked in PHP; this ordering only makes paging stable.
            default => $query->orderByRaw(PartnerIdentity::identityOnDocument('sales_orders').' asc'),
        };

        // A stable tie-break. Without it two customers with the same name or the same order
        // count can swap places between pages, so one is shown twice and another never.
        $query->orderByRaw(PartnerIdentity::identityOnDocument('sales_orders').' asc');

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
            ->count(DB::raw(PartnerIdentity::identityOnDocument('sales_orders')));
    }

    /**
     * @param  list<string>|null  $matching
     * @return Builder<SalesOrder>
     */
    private function candidateQuery(MetricContext $context, array $companyIds, ?array $matching): Builder
    {
        return $this->orderQuery($companyIds)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive())
            ->joinSub($this->partners->heads($companyIds), 'customer', fn ($join) => $join->on(
                'customer.identity',
                '=',
                DB::raw(PartnerIdentity::identityOnDocument('sales_orders')),
            ))
            ->when(
                $matching !== null,
                fn (Builder $q) => $q->whereIn(DB::raw(PartnerIdentity::identityOnDocument('sales_orders')), $matching ?? []),
            );
    }

    /**
     * One customer, in full. Returns null when the identity has no trade inside the caller's
     * companies — which is also the answer for an identity that exists only in a company the
     * caller cannot see, so probing for one is indistinguishable from asking for a stranger.
     *
     * @return array<string, mixed>|null
     */
    /**
     * Customers that have gone quiet by their own standard, not by a calendar rule.
     *
     * "Nothing for ninety days" is the rule every dashboard ships and it is wrong twice over: a
     * hospital that orders every Sunday has been missing for twelve weeks before it trips, and a
     * clinic that restocks twice a year trips every single time between orders. What makes silence
     * informative is the customer's own rhythm - the average gap between the orders they have
     * actually placed - and how many of those gaps have passed since the last one.
     *
     * Three decisions are in the SQL rather than above it, because they decide what the figure
     * means:
     *
     * - **At least three orders.** Two orders are one interval, and one interval is not a rhythm;
     *   it is a coincidence with a denominator. A customer with two orders can be read from the
     *   list, and this method says nothing about them.
     * - **Measured to the end of the period on screen, not to today.** An owner reading last
     *   quarter is asking who was quiet then. `now()` would answer a question about a period they
     *   are not looking at, and would make a finding about a closed quarter change every morning.
     * - **A zero span is excluded.** Three orders on one day have an average gap of nothing, and
     *   every day after would be infinitely overdue.
     *
     * Ranked by how many of the customer's own gaps have passed, which is the only ranking that
     * puts the weekly buyer's silence above the yearly buyer's.
     *
     * @param  float  $multiple  how many of the customer's own average gaps must have passed
     * @param  int  $minimumDays  a floor in days, so a daily buyer missing a long weekend is not a finding
     * @return list<array{identity: string, name: string, orders: int, first_order: string, last_order: string, days_since: int, average_gap: float, gaps_missed: float}>
     */
    public function gaps(
        MetricContext $context,
        float $multiple = 3.0,
        int $minimumDays = 14,
        int $limit = 50,
    ): array {
        if (! $context->hasCompanies() || ! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return [];
        }

        $identity = PartnerIdentity::identityOnDocument('sales_orders');
        $day = BusinessTime::localDate('date_order');
        $asOf = $context->range->end->toDateString();

        // The span in days over the gaps it contains: `count - 1` is safe under the HAVING below,
        // and `numeric` rather than integer division so a customer ordering every ten days does
        // not come back with an average gap of 3 and a half.
        $gap = "((MAX({$day}) - MIN({$day}))::numeric / (COUNT(*) - 1))";
        $since = "(?::date - MAX({$day}))::numeric";

        $rows = $this->orderQuery($context->companyIds)
            // Everything up to the end of the period on screen, and nothing after it: an order
            // placed since is not evidence about the period being read.
            ->where('date_order', '<', $context->range->utcEndExclusive())
            ->joinSub($this->partners->heads($context->companyIds), 'customer', fn ($join) => $join->on(
                'customer.identity',
                '=',
                DB::raw($identity),
            ))
            ->toBase()
            ->selectRaw(
                $identity.' as identity, customer.display_name as display_name, COUNT(*) as orders, '
                .'MIN('.$day.') as first_order, MAX('.$day.') as last_order, '
                .'(?::date - MAX('.$day.')) as days_since, '.$gap.' as average_gap, '
                .$since.' / '.$gap.' as gaps_missed',
                [$asOf, $asOf],
            )
            ->groupByRaw($identity.', customer.display_name')
            ->havingRaw('COUNT(*) >= 3')
            // A non-zero span. Three orders on one day have no gap to average.
            ->havingRaw('MAX('.$day.') > MIN('.$day.')')
            ->havingRaw($since.' >= ?', [$asOf, $minimumDays])
            ->havingRaw($since.' >= ? * '.$gap, [$asOf, $multiple])
            ->orderByRaw($since.' / '.$gap.' desc', [$asOf])
            ->orderByRaw($identity.' asc')
            ->limit($limit)
            ->get();

        return array_map(static fn (object $row): array => [
            'identity' => (string) $row->identity,
            'name' => (string) $row->display_name,
            'orders' => (int) $row->orders,
            'first_order' => (string) $row->first_order,
            'last_order' => (string) $row->last_order,
            'days_since' => (int) $row->days_since,
            'average_gap' => (float) $row->average_gap,
            'gaps_missed' => (float) $row->gaps_missed,
        ], $rows->all());
    }

    public function profile(MetricContext $context, CounterpartyKey $identity): ?array
    {
        if (! $context->hasCompanies() || ! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return null;
        }

        $companyIds = $context->companyIds;
        $profiles = $this->partners->profilesFor([(string) $identity], $companyIds);
        $profile = $profiles[(string) $identity] ?? null;

        if ($profile === null) {
            return null;
        }

        $lifetimeOrders = $this->orderQuery($companyIds)
            ->whereRaw(self::IDENTITY.' = ?', [(string) $identity]);

        $windowOrders = (clone $lifetimeOrders)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive());

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';

        $activity = $this->activityByCustomer($context, $companyIds, $identity, allTime: true);
        $key = (string) $identity;
        $canSeeReceivables = $context->can(Permissions::FINANCE_VIEW_RECEIVABLES);
        $canSeeCollections = $context->can(Permissions::FINANCE_VIEW);

        return [
            'id' => (string) $identity,
            ...$profile,
            'lifetime' => [
                'revenue' => $this->aggregator->sum($lifetimeOrders, $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
                'orders' => $activity[$key]['orders'] ?? 0,
                'first_order_at' => $activity[$key]['first_order'] ?? null,
                'last_order_at' => $activity[$key]['last_order'] ?? null,
            ],
            'window' => [
                'range' => $context->range,
                'revenue' => $this->aggregator->sum($windowOrders, $amount, 'currency_code', BusinessTime::local('date_order'), $context->reportingCurrency),
                'invoiced' => $this->aggregator->sum(
                    $this->invoiceQuery($companyIds)
                        ->whereRaw(self::IDENTITY.' = ?', [(string) $identity])
                        ->where('invoice_date', '>=', $context->range->startDate())
                        ->where('invoice_date', '<=', $context->range->endDate()),
                    // The same tax basis the ordered figure beside it is read on. Odoo signs
                    // both bases into the company's books, so there is nothing to compute here
                    // — only a column to choose. Read on the gross column whatever the reader
                    // asked for, this tile showed 105.000 invoiced against 100.000 ordered for
                    // one trade, which reads as an overbilling and was a difference of basis.
                    $context->includeTax ? 'amount_total_signed' : 'amount_untaxed_signed',
                    // `company_currency_code`, not `currency_code`. Odoo keeps two totals on
                    // every invoice and the `*_signed` one is already in the company's own
                    // books — the migration says so at
                    // `2026_01_01_000600_create_accounting_tables.php:78`. Pairing it with the
                    // document's currency told the converter a dirham figure was dinars and
                    // then converted it from dinars again: a Dubai entity billing a Kuwaiti
                    // hospital 100.000 KWD showed 1,225.000 KWD here, and 15,006.25 AED when
                    // the same page was asked in dirhams. `FinanceMetrics` has always paired
                    // these columns correctly, so the finance screen and this one disagreed.
                    'company_currency_code',
                    'invoice_date',
                    $context->reportingCurrency,
                ),
                /*
                 * Gated on `finance.view`, like every other door into the payment register.
                 *
                 * This figure was published to anyone who could open the customer at all. The
                 * Sales viewer role holds `sales.view_customers` and no finance permission, and
                 * its own description reads "No financial, cost or margin figures" — and this
                 * handed it the money collected from that customer in the period. The payment
                 * rows below were gated, so the detail was withheld from a reader who was given
                 * the total.
                 */
                'collected' => $canSeeCollections
                    ? $this->aggregator->sum(
                        $this->paymentsFor($companyIds, $identity)
                            ->where('date', '>=', $context->range->startDate())
                            ->where('date', '<=', $context->range->endDate()),
                        'amount',
                        'currency_code',
                        'date',
                        $context->reportingCurrency,
                    )
                    : Metric::unavailable(Unavailable::NOT_PERMITTED),
            ],
            'open_balance' => $canSeeReceivables
                // A settled customer's nought carries the reporting currency, as every other
                // money figure on this profile does. {@see self::listView()} for what the bare
                // decimal did to the two clients' precision.
                ? ($this->openReceivableByCustomer($context, $companyIds, $identity)[$key] ?? Metric::ok(Money::of('0', $context->reportingCurrency)))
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
    public function recentDocuments(MetricContext $context, CounterpartyKey $identity, int $limit = 10): array
    {
        $companyIds = $context->companyIds;

        return [
            'orders' => $this->orderQuery($companyIds)
                ->whereRaw(self::IDENTITY.' = ?', [(string) $identity])
                ->orderByDesc('date_order')->orderByDesc('id')->limit($limit)->get(),
            'invoices' => $this->invoiceQuery($companyIds)
                ->whereRaw(self::IDENTITY.' = ?', [(string) $identity])
                ->orderByDesc('invoice_date')->orderByDesc('id')->limit($limit)->get(),
            // `finance.view`, the gate the whole payment register sits behind. This asked for
            // `finance.view_receivables` until V2.1, while the `payments` report published every
            // one of these rows for every customer at once on `finance.view` — so the stricter
            // gate here withheld a customer's receipts from a reader who could already list them,
            // and the permission catalogue describes receivables as balances outstanding, not
            // receipts.
            'payments' => $context->can(Permissions::FINANCE_VIEW)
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
    private function aging(MetricContext $context, array $companyIds, CounterpartyKey $identity): array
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
            $query = $this->openInvoiceQuery($companyIds)->whereRaw(self::IDENTITY.' = ?', [(string) $identity]);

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
                // The company's own currency, because that is what Odoo's `*_signed` columns
                // are already in. See the note on `invoiced` above.
                'company_currency_code',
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
     * @return array<string, Metric>
     */
    private function revenueByCustomer(MetricContext $context, array $companyIds, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';

        $base = $this->orderQuery($companyIds)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive())
            ->when($only !== null, fn (Builder $q) => $q->whereIn(DB::raw(self::IDENTITY), $only ?? []));

        return $this->moneyByIdentity($base, $amount, BusinessTime::localDate('date_order'), $context);
    }

    /**
     * One money figure per customer identity, grouped as finely as conversion actually needs.
     *
     * Where the scope holds nothing but the reporting currency there is no rate to look up, so
     * the sum is one row per customer straight out of the database. Where it does hold a foreign
     * currency the old grouping is unavoidable: a rate belongs to a currency, a date and a
     * company, so the database returns one row per (customer, currency, day, company) and the
     * pieces are folded here, which is what keeps a customer who buys in two currencies from
     * being reported as a partial total.
     *
     * This is where the customer list spent its time. Both groupings produce the same figures;
     * the difference is how many rows cross into PHP to produce them — one a customer, against
     * one for every day each customer traded on in every currency.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $base
     * @return array<string, Metric>
     */
    private function moneyByIdentity(
        Builder $base,
        string $amountExpression,
        string $dateExpression,
        MetricContext $context,
        string $currencyColumn = 'currency_code',
    ): array {
        // Not models: five columns of a GROUP BY, read once and thrown away. Hydrating them as
        // Eloquent models cost 503ms against 138ms for the same 48,000 rows as plain objects.
        $query = $base->toBase();

        if (! $this->aggregator->needsConversion($query, $currencyColumn, $context->reportingCurrency)) {
            $rows = (clone $query)
                ->selectRaw(self::IDENTITY.' as identity, SUM('.$amountExpression.') as agg_amount, COUNT(*) as agg_count')
                ->groupBy('identity')
                ->get();

            $out = [];

            foreach ($rows as $row) {
                $out[(string) $row->identity] = Metric::ok(
                    // A decimal string from PostgreSQL's numeric type: never cast to float.
                    Money::of((string) $row->agg_amount, $context->reportingCurrency),
                    ['records' => (int) $row->agg_count, 'currencies' => [$context->reportingCurrency]],
                );
            }

            return $out;
        }

        return $this->aggregator->sumByKey(
            $query,
            self::IDENTITY,
            $amountExpression,
            $currencyColumn,
            $dateExpression,
            $context->reportingCurrency,
        );
    }

    /** @return array<string, Metric> */
    private function openReceivableByCustomer(MetricContext $context, array $companyIds, ?CounterpartyKey $identity = null, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }

        $base = $this->openInvoiceQuery($companyIds)
            ->when($identity !== null, fn (Builder $q) => $q->whereRaw(self::IDENTITY.' = ?', [(string) $identity]))
            ->when($only !== null, fn (Builder $q) => $q->whereIn(DB::raw(self::IDENTITY), $only ?? []));

        // The residual signed into the company's books, so the fold has to be told that is
        // the currency it is in. The orders path above leaves the default, because an order's
        // `amount_untaxed` really is in the document's currency.
        return $this->moneyByIdentity($base, 'amount_residual_signed', 'invoice_date::date', $context, 'company_currency_code');
    }

    /**
     * Order counts and first/last dates. Counts are over the window unless allTime is set,
     * because "orders" beside a date range means orders in that range.
     *
     * @return array<string, array{orders: int, first_order: ?string, last_order: ?string}>
     */
    private function activityByCustomer(MetricContext $context, array $companyIds, ?CounterpartyKey $identity = null, bool $allTime = false): array
    {
        $query = $this->orderQuery($companyIds)
            ->when($identity !== null, fn (Builder $q) => $q->whereRaw(self::IDENTITY.' = ?', [(string) $identity]))
            ->when(! $allTime, fn (Builder $q) => $q
                ->where('date_order', '>=', $context->range->utcStart())
                ->where('date_order', '<', $context->range->utcEndExclusive()));

        return $query
            ->selectRaw(self::IDENTITY.' as identity, COUNT(*) as orders, MIN('.BusinessTime::localDate('date_order').') as first_order, MAX('.BusinessTime::localDate('date_order').') as last_order')
            ->groupBy('identity')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->identity => [
                'orders' => (int) $row->orders,
                'first_order' => $row->first_order ? CarbonImmutable::parse($row->first_order)->toIso8601String() : null,
                'last_order' => $row->last_order ? CarbonImmutable::parse($row->last_order)->toIso8601String() : null,
            ]])
            ->all();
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
            //
            // And the same customer documents the dashboard counts: `invoicedSales()`, not
            // `customerDocuments()`. This query used to take all three customer types while
            // FinanceMetrics::netInvoicedSales() took two, so a business issuing sales receipts
            // found the sum of its customer-profile invoiced figures exceeding the dashboard's
            // net invoiced sales by the receipts, with no stated reason. Whether a receipt is
            // revenue depends on how the company configures them, which is why neither figure
            // claims it — see Invoice::INVOICED_SALES_TYPES.
            ->invoicedSales()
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
    private function paymentsFor(array $companyIds, CounterpartyKey $identity): Builder
    {
        return $this->paymentQuery($companyIds)
            // The account as well as the contact ids. `contactsUnder()` returns Odoo ids, and an
            // Odoo id names a contact only inside one account — without this predicate a payment
            // the other account received from its own partner 42 landed on this customer's page.
            ->where('odoo_connection_id', $identity->connectionId)
            ->whereIn('partner_odoo_id', $this->partners->contactsUnder($identity, $companyIds));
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
