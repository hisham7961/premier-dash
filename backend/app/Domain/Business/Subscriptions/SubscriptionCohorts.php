<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\SalesOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cohorts and subscription lifetime — V3 §17's last two figures, and the one that splits in half.
 *
 * Cohort retention is two questions wearing one name, and this platform can answer them from two
 * different places:
 *
 * - **Who is in a cohort** comes from Odoo. `first_contract_date` is the day the customer first
 *   signed anything, which is exactly what a cohort is cut on, and `subscription_start_date` stands
 *   in where Odoo did not fill it. No observation is needed and none is used.
 * - **What happened to a cohort since** comes from this platform's own observations, because
 *   Odoo does not record what a subscription was worth last March. So a cohort's retention is
 *   reported only for the month ends this platform actually observed, and the months before that
 *   are reported as unobserved rather than as nought retention — which is the difference between
 *   "they all left" and "we were not watching".
 *
 * Subscription lifetime splits the same way and is reported in two figures rather than one
 * average, because mixing them understates the answer badly. A book of contracts that are all
 * still running has an average *completed* lifetime of nothing at all, and an average *elapsed*
 * lifetime of however long they have run — and only the second is informative. Both are read from
 * Odoo's own dates, so neither needs an observation.
 */
final class SubscriptionCohorts
{
    /** How many month ends after its own month a cohort is followed for. */
    public const HORIZON_MONTHS = 12;

    /**
     * Cohort retention by month of first contract.
     *
     * @param  list<int>  $companies
     * @return array{cohorts: list<array<string, mixed>>, horizon: int, coverage: array<string, mixed>, basis: string, basis_ar: string}
     */
    public static function retention(array $companies, int $months = 6): array
    {
        $months = max(1, min(24, $months));
        $today = BusinessTime::today();
        $coverage = self::coverageOf($companies);

        if ($companies === []) {
            return self::empty($coverage, $months);
        }

        $cohortRows = DB::table('sales_orders')
            ->selectRaw("to_char(date_trunc('month', coalesce(first_contract_date, subscription_start_date)), 'YYYY-MM') as cohort")
            ->selectRaw('count(*) as subscriptions')
            /*
             * Distinct (account, commercial partner) PAIRS. An Odoo id identifies a partner only
             * inside one database and Odoo numbers every database's partners from 1, so counting
             * distinct commercial ids reported two accounts' unrelated partners of the same id as
             * one customer — an undercount wherever the scope spans two accounts, which on the
             * owner's benchmark dataset is every partner. A row tuple rather than a
             * concatenation, because that is PostgreSQL's own way of counting distinct pairs and
             * it keeps a null member as a value instead of dropping the row.
             */
            ->selectRaw('count(distinct (odoo_connection_id, coalesce(commercial_partner_odoo_id, partner_odoo_id))) as customers')
            ->selectRaw('min(id) as any_order')
            ->whereIn('company_id', $companies)
            ->whereNull('removed_at')
            /*
             * The confirmed-order bar, the same one `FactSource` applies to every snapshot
             * metric and for the reason its comment gives: a quotation commits nobody to
             * anything. A draft or cancelled subscription order reached this query and not the
             * grid behind the cells — the grid filters the OBSERVATION's own stage — so it
             * inflated the denominator alone and understated the retention of a cohort it was
             * never a member of.
             */
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->where('is_subscription', true)
            ->whereNotNull(DB::raw('coalesce(first_contract_date, subscription_start_date)'))
            ->where(DB::raw('coalesce(first_contract_date, subscription_start_date)'), '>=', $today->subMonths($months)->startOfMonth()->toDateString())
            ->groupBy('cohort')
            ->orderBy('cohort')
            ->get();

        /*
         * Every cell of the grid, then one query, then the rows.
         *
         * This used to ask the database once per cohort per month end. Thirteen cohorts followed
         * for thirteen months is up to 169 round trips for one screen, each repeating the same
         * `distinct on` over the same observations: measured on the §48 benchmark it was 92
         * queries and 3.1 seconds for a twelve-month table. The work was never the problem —
         * each query took 29 ms — the count of them was.
         */
        $plan = [];

        foreach ($cohortRows as $row) {
            $plan[(string) $row->cohort] = self::periodsOf((string) $row->cohort, $today, $coverage);
        }

        $billing = self::billingGrid($companies, $plan);
        $cohorts = [];

        foreach ($cohortRows as $row) {
            $cohortMonth = (string) $row->cohort;
            $size = (int) $row->subscriptions;

            $cohorts[] = [
                'cohort' => $cohortMonth,
                'subscriptions' => $size,
                'customers' => (int) $row->customers,
                'periods' => self::followCohort($cohortMonth, $size, $plan[$cohortMonth], $billing),
            ];
        }

        return [
            'cohorts' => $cohorts,
            'horizon' => self::HORIZON_MONTHS,
            'coverage' => $coverage,
            'basis' => 'Membership is read from the date Odoo records as the customer\'s first contract, over confirmed subscription orders Odoo still holds. Retention is read from what this platform observed at each month end, so a month before observation began is reported as unobserved rather than as nought.',
            'basis_ar' => 'تُقرأ عضوية الفوج من التاريخ الذي يسجّله أودو لأول عقد للعميل، على أوامر الاشتراك المؤكَّدة التي ما يزال أودو يحملها. أما الاحتفاظ فيُقرأ مما لاحظته هذه المنصة في نهاية كل شهر، لذلك يُعرض أي شهر سابق لبدء الملاحظة على أنه غير ملاحَظ لا على أنه احتفاظ صفري.',
        ];
    }

    /**
     * Which month ends a cohort is followed across, and which of them this platform observed.
     *
     * No query: the walk is calendar arithmetic, and separating it from the counting is what lets
     * every cohort's cells be asked for at once. A month end after today is not a period at all —
     * the cohort has not reached it — and a month end before observation began is a period that
     * is reported as unobserved.
     *
     * @param  array<string, mixed>  $coverage
     * @return list<array{month: string, offset: int, observed: bool, as_of: string}>
     */
    private static function periodsOf(string $cohortMonth, CarbonImmutable $today, array $coverage): array
    {
        $start = CarbonImmutable::parse($cohortMonth.'-01');
        $observedFrom = $coverage['from'] === null ? null : CarbonImmutable::parse((string) $coverage['from']);
        $periods = [];

        for ($offset = 0; $offset <= self::HORIZON_MONTHS; $offset++) {
            $monthEnd = $start->addMonths($offset)->endOfMonth()->startOfDay();

            if ($monthEnd->greaterThan($today)) {
                break;
            }

            $periods[] = [
                'month' => $start->addMonths($offset)->format('Y-m'),
                'offset' => $offset,
                'observed' => $observedFrom !== null && ! $monthEnd->lessThan($observedFrom),
                'as_of' => $monthEnd->toDateString(),
            ];
        }

        return $periods;
    }

    /**
     * How many of one cohort were still billing at each month end this platform observed.
     *
     * @param  list<array{month: string, offset: int, observed: bool, as_of: string}>  $periods
     * @param  array<string, int>  $billing  keyed `cohort|as_of`
     * @return list<array{month: string, offset: int, observed: bool, still_billing: ?int, retention_percent: ?string, inconsistent: bool}>
     */
    private static function followCohort(string $cohortMonth, int $size, array $periods, array $billing): array
    {
        $rows = [];

        foreach ($periods as $period) {
            // Absent from the grid means nobody in this cohort was billing at that month end,
            // which is nought and not null. Null is reserved for a month nobody observed.
            $count = $period['observed']
                ? ($billing[$cohortMonth.'|'.$period['as_of']] ?? 0)
                : null;

            /*
             * More of a cohort billing than the cohort holds is arithmetically impossible, so if
             * it ever happens again the numerator and the denominator have drifted apart once
             * more and the ratio is meaningless. It is published as an inconsistency with the
             * count beside it rather than as a figure above a hundred per cent: a cell reading
             * 200.0% does not tell the reader that something is broken, it tells them this grid
             * cannot be trusted anywhere, which costs the cells that are right.
             */
            $inconsistent = $count !== null && $count > $size;

            $rows[] = [
                'month' => $period['month'],
                'offset' => $period['offset'],
                'observed' => $period['observed'],
                'still_billing' => $count,
                'retention_percent' => $count === null || $size === 0 || $inconsistent
                    ? null
                    : (string) BigDecimal::of($count)
                        ->multipliedBy(100)
                        ->dividedBy(BigDecimal::of($size), 1, RoundingMode::HalfUp),
                'inconsistent' => $inconsistent,
            ];
        }

        return $rows;
    }

    /**
     * How many of each cohort's subscriptions were billing at each month end — the whole grid.
     *
     * ## What it answers
     *
     * For one cell: the latest observation on or before that month end, per subscription,
     * restricted to that cohort and counted only where the stage is a billing one and an amount
     * was recorded. The same question the per-cell query asked, for every cell at once.
     *
     * ## How, and why not a lateral
     *
     * A subscription's "latest observation on or before D" changes only when a new observation
     * arrives, so each observation IS the answer for every D from its own date until the day
     * before the next one. `lead()` gives that interval in one pass, and the cells then join
     * against it: one scan of the observations and a hash join, instead of one `distinct on` per
     * cell. A `join lateral` over the cells would have been a smaller diff and would have run the
     * inner query once per cell all the same — the round trips would have gone and the work
     * would not.
     *
     * The tie-break matches the per-cell query it replaces. That query took the latest
     * `(observed_on, id)` descending; here two observations on the same day give the earlier one
     * `next_on` equal to that same day, so `next_on > as_of` fails for it and the later id is the
     * one that counts. Same row, both ways — and in fact neither can happen, because
     * `subscription_observations` carries a unique index on `(sales_order_id, observed_on)`. The
     * ordering is kept because the agreement with the query it replaces should not depend on a
     * constraint in another file.
     *
     * ## Unobserved months
     *
     * Not this method's business. A month before observation began has no row here and no row is
     * asked for: `periodsOf()` marks it unobserved and `followCohort()` reports it as null rather
     * than as nought. A cohort that really did go to nought in an observed month is absent from
     * the grid too — and absent means nought there, which is why the two cases are separated
     * before they reach this query rather than after.
     *
     * @param  list<int>  $companies
     * @param  array<string, list<array{month: string, offset: int, observed: bool, as_of: string}>>  $plan
     * @return array<string, int> keyed `cohort|as_of`
     */
    private static function billingGrid(array $companies, array $plan): array
    {
        /** @var array<string, array{0: string, 1: string}> $cells */
        $cells = [];

        foreach ($plan as $cohortMonth => $periods) {
            foreach ($periods as $period) {
                if ($period['observed']) {
                    $cells[$cohortMonth.'|'.$period['as_of']] = [(string) $cohortMonth, $period['as_of']];
                }
            }
        }

        if ($cells === [] || $companies === []) {
            return [];
        }

        $values = implode(', ', array_fill(0, count($cells), '(?, ?::date)'));
        $companyPlaceholders = implode(', ', array_fill(0, count($companies), '?'));
        $eligible = implode(', ', array_fill(0, count(SalesOrder::ELIGIBLE_STATES), '?'));
        $billing = implode(', ', array_fill(0, count(SubscriptionState::BILLING), '?'));

        // Positional bindings, so the order below is the order the placeholders appear in the
        // statement: the CTE's company list and order states first, then the cell values, then
        // the billing stages in the outer where.
        $bindings = [...array_map('intval', $companies), ...SalesOrder::ELIGIBLE_STATES];

        foreach ($cells as [$cohortMonth, $asOf]) {
            $bindings[] = $cohortMonth;
            $bindings[] = $asOf;
        }

        $bindings = [...$bindings, ...SubscriptionState::BILLING];

        /*
         * `so.removed_at is null` and the confirmed-order bar, so that the numerator and the
         * denominator read the same rows.
         *
         * The cohort-size query above applies both. This one applied neither, so an order Odoo
         * no longer has stayed in the cell count while leaving the cohort it was counted
         * against: two still billing out of a cohort of one, published as 200.0% retention. The
         * two queries are far apart in this file and that is exactly how the predicates drifted,
         * so each is named here against the other.
         */
        $rows = DB::select(
            <<<SQL
            with scoped as (
                select
                    o.sales_order_id,
                    o.observed_on,
                    o.subscription_state,
                    o.recurring_monthly,
                    to_char(date_trunc('month', coalesce(so.first_contract_date, so.subscription_start_date)), 'YYYY-MM') as cohort,
                    lead(o.observed_on) over (partition by o.sales_order_id order by o.observed_on, o.id) as next_on
                  from subscription_observations o
                  join sales_orders so on so.id = o.sales_order_id
                 where o.company_id in ({$companyPlaceholders})
                   and so.removed_at is null
                   and so.state in ({$eligible})
            )
            select g.cohort, g.as_of, count(*) as billing
              from (values {$values}) as g(cohort, as_of)
              join scoped s
                on s.cohort = g.cohort
               and s.observed_on <= g.as_of
               and (s.next_on is null or s.next_on > g.as_of)
             where s.subscription_state in ({$billing})
               and s.recurring_monthly is not null
             group by g.cohort, g.as_of
            SQL,
            $bindings,
        );

        $grid = [];

        foreach ($rows as $row) {
            $grid[$row->cohort.'|'.substr((string) $row->as_of, 0, 10)] = (int) $row->billing;
        }

        return $grid;
    }

    /**
     * Subscription lifetime, in two figures that must not be averaged together.
     *
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    public static function lifetime(array $companies): array
    {
        if ($companies === []) {
            return self::noLifetime('no_company_in_scope');
        }

        $ended = DB::table('sales_orders')
            ->selectRaw('count(*) as subscriptions')
            ->selectRaw('avg(subscription_end_date - coalesce(subscription_start_date, first_contract_date)) as mean_days')
            ->selectRaw('percentile_cont(0.5) within group (order by (subscription_end_date - coalesce(subscription_start_date, first_contract_date))) as median_days')
            ->whereIn('company_id', $companies)
            ->whereNull('removed_at')
            // The same confirmed-order bar as everywhere else. A CANCELLED subscription order
            // carrying a start and an end date was published as a completed lifetime, so the
            // figure an owner reads as "how long do our subscriptions last" was averaged over
            // contracts that were cancelled rather than served. The running arm below has
            // always filtered its stage; this arm filtered nothing.
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->where('is_subscription', true)
            // An end date is written down when a fixed term is signed. A lifetime is completed once the
            // day has passed and the contract is no longer live, and until then it is running.
            ->where('subscription_end_date', '<', BusinessTime::today()->toDateString())
            ->where(static fn ($over) => $over->whereNull('subscription_state')->orWhereNotIn('subscription_state', SubscriptionState::LIVE))
            ->whereNotNull(DB::raw('coalesce(subscription_start_date, first_contract_date)'))
            ->where('subscription_end_date', '>=', DB::raw('coalesce(subscription_start_date, first_contract_date)'))
            ->first();

        $running = DB::table('sales_orders')
            ->selectRaw('count(*) as subscriptions')
            ->selectRaw('avg('.BusinessTime::todaySql().' - coalesce(subscription_start_date, first_contract_date)) as mean_days')
            ->whereIn('company_id', $companies)
            ->whereNull('removed_at')
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->where('is_subscription', true)
            ->whereIn('subscription_state', SubscriptionState::LIVE)
            ->whereNotNull(DB::raw('coalesce(subscription_start_date, first_contract_date)'))
            ->first();

        return [
            /*
             * Completed lifetimes: contracts that are over, with both a start and an end. The only
             * figure here that is a lifetime in the ordinary sense, and the one that is biased by
             * construction — a business whose contracts mostly still run has few of these, and the
             * few it has are its shortest. The count beside it is what makes that visible.
             */
            'completed' => [
                'subscriptions' => (int) ($ended->subscriptions ?? 0),
                'mean_days' => $ended?->mean_days === null ? null : (string) BigDecimal::of((string) $ended->mean_days)->toScale(1, RoundingMode::HalfUp),
                'median_days' => $ended?->median_days === null ? null : (string) BigDecimal::of((string) $ended->median_days)->toScale(1, RoundingMode::HalfUp),
            ],
            /*
             * Elapsed so far, for contracts still live. Not a lifetime and not a forecast of one:
             * a contract running for 400 days has run for 400 days and may run for a decade.
             */
            'running' => [
                'subscriptions' => (int) ($running->subscriptions ?? 0),
                'mean_days_so_far' => $running?->mean_days === null ? null : (string) BigDecimal::of((string) $running->mean_days)->toScale(1, RoundingMode::HalfUp),
            ],
            'reason' => null,
            'basis' => 'Read from the start and end dates Odoo records, not from this platform\'s observations. A contract is completed once its end date has passed and it no longer runs. Completed and running lifetimes are reported apart because averaging them together understates the answer by however many contracts are still open.',
            'basis_ar' => 'مقروء من تاريخَي البدء والانتهاء اللذين يسجّلهما أودو، لا من ملاحظات هذه المنصة. ويُعدّ العقد منتهياً متى مضى تاريخ انتهائه ولم يعد سارياً. وتُعرض الأعمار المنتهية والجارية منفصلةً لأن حساب متوسط واحد لهما معاً يقلّل من الإجابة بمقدار عدد العقود التي ما تزال مفتوحة.',
        ];
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private static function coverageOf(array $companies): array
    {
        if ($companies === []) {
            return ['from' => null, 'to' => null, 'days_observed' => 0, 'span_days' => 0, 'gap_days' => 0, 'subscriptions_last_seen' => 0];
        }

        $connections = DB::table('companies')->whereIn('id', $companies)->distinct()->pluck('odoo_connection_id');

        $records = [];

        foreach ($connections as $connectionId) {
            $one = SubscriptionCoverage::forConnection((int) $connectionId);

            if ($one['from'] !== null) {
                $records[] = $one;
            }
        }

        if ($records === []) {
            return ['from' => null, 'to' => null, 'days_observed' => 0, 'span_days' => 0, 'gap_days' => 0, 'subscriptions_last_seen' => 0];
        }

        /*
         * The merged record has to describe the merged scope, and a per-connection fact used as
         * if it were global does not.
         *
         * `from` is the LATEST first observation, not the earliest. A cohort spanning two accounts
         * may only be reported from the day every account in it was being watched: taking the
         * earliest claimed an observation boundary no single connection has, and a month in which
         * one account had not yet been connected was reported as a month in which that account's
         * customers had all gone — a cohort that reads as total churn and was never observed.
         *
         * `days_observed` was `max()` of the per-connection counts, which is the days ONE of them
         * ran. It is now the count of distinct days ANY of them ran, which is what the figure is
         * read as. `span_days` comes from the merged boundaries rather than from whichever
         * connection had the longest span, and `gap_days` is derived from those two rather than
         * taken from whichever connection had the biggest gap — three independent maxima could
         * not describe one record and did not add up to each other.
         *
         * `subscriptions_last_seen` stays a sum: it is a count of contracts, and the contracts of
         * two accounts are two sets of contracts.
         */
        $from = max(array_column($records, 'from'));
        $to = max(array_column($records, 'to'));

        $span = (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
        $span = max(0, $span);

        return [
            'from' => $from,
            'to' => $to,
            'days_observed' => self::daysAnyConnectionRan($connections->map(static fn (int|string $id): int => (int) $id)->all(), $from, $to),
            'span_days' => $span,
            'gap_days' => max(0, $span - self::daysAnyConnectionRan($connections->map(static fn (int|string $id): int => (int) $id)->all(), $from, $to)),
            'subscriptions_last_seen' => array_sum(array_column($records, 'subscriptions_last_seen')),
        ];
    }

    /**
     * How many distinct days any of these connections was observed, inside a window.
     *
     * One query over the run log rather than the sum of per-connection counts: two accounts
     * observed on the same thirty days were watched on thirty days, not sixty, and whichever of
     * them ran longest was not the answer either.
     *
     * @param  list<int>  $connections
     */
    private static function daysAnyConnectionRan(array $connections, string $from, string $to): int
    {
        if ($connections === []) {
            return 0;
        }

        return (int) DB::table('subscription_observation_runs')
            ->whereIn('odoo_connection_id', $connections)
            ->where('observed_on', '>=', $from)
            ->where('observed_on', '<=', $to)
            ->distinct()
            ->count('observed_on');
    }

    /** @param array<string, mixed> $coverage */
    private static function empty(array $coverage, int $months): array
    {
        return [
            'cohorts' => [],
            'horizon' => self::HORIZON_MONTHS,
            'coverage' => $coverage,
            'basis' => 'No company is in scope.',
            'basis_ar' => 'لا توجد شركة ضمن النطاق.',
        ];
    }

    /** @return array<string, mixed> */
    private static function noLifetime(string $reason): array
    {
        return [
            'completed' => ['subscriptions' => 0, 'mean_days' => null, 'median_days' => null],
            'running' => ['subscriptions' => 0, 'mean_days_so_far' => null],
            'reason' => $reason,
            'basis' => 'No company is in scope.',
            'basis_ar' => 'لا توجد شركة ضمن النطاق.',
        ];
    }
}
