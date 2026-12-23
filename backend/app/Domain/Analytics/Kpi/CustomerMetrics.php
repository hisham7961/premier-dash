<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\SalesOrder;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who is buying.
 *
 * Customers are identified by their COMMERCIAL partner — Odoo's top-level company record —
 * so a hospital's three delivery addresses count as one customer rather than three. Using
 * partner_id directly would make "new customers" rise every time someone adds a contact.
 *
 * And by the Odoo ACCOUNT the partner was read from, because an Odoo id identifies a partner
 * only inside one database: Odoo numbers every database's partners from 1, so two connected
 * accounts collide on every one of them. Each of the three figures here was wrong in its own way
 * on a scope spanning two accounts — `activeCustomerCount` undercounted, `topCustomers` added two
 * businesses' revenue under one name, and `newVersusReturning` reported a genuinely new customer
 * as returning because the other account had traded with ITS partner of the same id earlier. The
 * last is the one an owner cannot sanity-check: a new customer reported as returning looks like
 * ordinary good news.
 */
class CustomerMetrics
{
    /** The customer identity on `sales_orders`: the account and the commercial partner. */
    private const IDENTITY = "sales_orders.odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || sales_orders.commercial_partner_odoo_id";

    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly WhatWasRead $read,
    ) {}

    /**
     * New versus returning, by first-ever order date.
     *
     * "New" means the customer's first confirmed order anywhere in the mirrored history
     * falls inside the range — not merely that they had no order in the previous period,
     * which would relabel a dormant long-standing customer as new.
     *
     * @return array{new: Metric, returning: Metric, total: Metric}
     */
    public function newVersusReturning(MetricContext $context): array
    {
        if (($guard = $this->guard($context)) !== null) {
            return ['new' => $guard, 'returning' => $guard, 'total' => $guard];
        }

        /*
         * The first order EVER from this customer, in this account. Grouped on the commercial id
         * alone, a customer new to Alpha inherited the first-order date of Beta's unrelated
         * partner of the same id — and the join below then filed them under "returning".
         */
        $firstOrders = SalesOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->whereNotNull('commercial_partner_odoo_id')
            ->selectRaw(self::IDENTITY.' as identity, MIN('.BusinessTime::localDate('date_order').') as first_order')
            ->groupByRaw(self::IDENTITY);

        $active = $this->baseQuery($context)
            ->whereNotNull('commercial_partner_odoo_id')
            ->selectRaw(self::IDENTITY.' as identity')
            ->distinct();

        $rows = DB::query()
            ->fromSub($active, 'a')
            ->joinSub($firstOrders, 'f', 'f.identity', '=', 'a.identity')
            /*
             * Calendar dates, bound against a calendar date.
             *
             * `f.first_order` is `MIN(BusinessTime::localDate('date_order'))` — a business-local
             * `date`, not an instant. The bounds used to be `utcStart()` and `utcEndExclusive()`,
             * and PostgreSQL resolves an untyped parameter sitting opposite a `date` to `date`
             * and truncates the time: Kuwait's +03:00 turned `2026-05-31 21:00` into
             * `2026-05-31`, so the window was one whole day early at both ends. A customer whose
             * first order ever was the last day of the month was filed as returning, and one
             * whose first order was the evening before the month began was published as new.
             *
             * Nothing on screen contradicted it, because `total_count` is counted on the
             * unfiltered join and `new + returning = total` by construction.
             */
            ->selectRaw(
                'COUNT(*) FILTER (WHERE f.first_order >= ? AND f.first_order <= ?) as new_count, COUNT(*) as total_count',
                [$context->range->startDate(), $context->range->endDate()],
            )
            ->first();

        $new = (int) ($rows->new_count ?? 0);
        $total = (int) ($rows->total_count ?? 0);

        return array_map(
            fn (int $customers): Metric => $this->read->marked(Metric::ok($customers), $context, WhatWasRead::ORDERS),
            ['new' => $new, 'returning' => $total - $new, 'total' => $total],
        );
    }

    public function activeCustomerCount(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context)) !== null) {
            return $guard;
        }

        // Distinct PAIRS. Counting distinct commercial ids reported two accounts' partner 42 as
        // one customer, so the headline undercounted by every collision — which on a two-account
        // installation is every partner.
        return $this->read->marked(Metric::ok(
            (int) $this->baseQuery($context)
                ->whereNotNull('commercial_partner_odoo_id')
                ->distinct()
                ->count(DB::raw(self::IDENTITY)),
        ), $context, WhatWasRead::ORDERS);
    }

    /**
     * Top customers by confirmed order value.
     *
     * @return list<array{key: string, partner_odoo_id: int, name: string, value: ?string, orders: int, state: string}>
     */
    public function topCustomers(MetricContext $context, int $limit = 10): array
    {
        if ($this->guard($context) !== null) {
            return [];
        }

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';

        $groups = $this->baseQuery($context)
            ->whereNotNull('commercial_partner_odoo_id')
            ->selectRaw(self::IDENTITY.' as identity, MAX(commercial_partner_odoo_id) as partner_odoo_id, MAX(partner_name) as partner_label, currency_code as agg_currency, '.BusinessTime::localDate('date_order')." as agg_date, company_id as agg_company, SUM({$amount}) as agg_amount, COUNT(*) as agg_count")
            ->groupByRaw(self::IDENTITY.', agg_currency, agg_date, agg_company')
            ->get()
            ->groupBy('identity');

        $result = [];

        foreach ($groups as $identity => $rows) {
            $metric = $this->aggregator->fold($rows, $context->reportingCurrency);

            $result[] = [
                /*
                 * `key` is the identity — the pair — and is what distinguishes two accounts'
                 * top customers from each other. `partner_odoo_id` stays beside it as the Odoo
                 * id it has always been, which is still the right answer to "what is this
                 * partner's id in its own database" and the wrong one to "which customer is
                 * this". `BarList.vue` already prefers `row.key` over it.
                 */
                'key' => (string) $identity,
                'partner_odoo_id' => (int) $rows->first()->partner_odoo_id,
                'name' => (string) ($rows->first()->partner_label ?? '—'),
                'value' => $metric->decimal(),
                'orders' => (int) $rows->sum(static fn ($r) => (int) $r->agg_count),
                'state' => $metric->state,
                'rank' => PartnerIdentity::rankOf($metric),
            ];
        }

        /*
         * An unavailable revenue sorts below every known amount, not as nought.
         *
         * This comparator read `BigDecimal::of($b['value'] ?? '0')`, and `decimal()` is null
         * exactly when the fold reported unavailable — a window with no exchange rate on file.
         * So a customer whose revenue could not be converted was placed among known amounts as
         * though it were nought, and could hold a slot in the top ten carrying `value: null`.
         * Every other ranking in this module goes through `compareRanks` for this reason.
         */
        usort($result, static fn (array $a, array $b) => PartnerIdentity::compareRanks($b['rank'], $a['rank']));

        return array_map(
            static function (array $row): array {
                unset($row['rank']);

                return $row;
            },
            array_slice($result, 0, $limit),
        );
    }

    /** @return Builder<SalesOrder> */
    private function baseQuery(MetricContext $context): Builder
    {
        return SalesOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive());
    }

    private function guard(MetricContext $context): ?Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return $this->read->missing($context, WhatWasRead::ORDERS);
    }
}
