<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Support\BusinessTime;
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
            ->selectRaw('count(distinct coalesce(commercial_partner_odoo_id, partner_odoo_id)) as customers')
            ->selectRaw('min(id) as any_order')
            ->whereIn('company_id', $companies)
            ->whereNull('removed_at')
            ->where('is_subscription', true)
            ->whereNotNull(DB::raw('coalesce(first_contract_date, subscription_start_date)'))
            ->where(DB::raw('coalesce(first_contract_date, subscription_start_date)'), '>=', $today->subMonths($months)->startOfMonth()->toDateString())
            ->groupBy('cohort')
            ->orderBy('cohort')
            ->get();

        $cohorts = [];

        foreach ($cohortRows as $row) {
            $cohortMonth = (string) $row->cohort;
            $size = (int) $row->subscriptions;

            $cohorts[] = [
                'cohort' => $cohortMonth,
                'subscriptions' => $size,
                'customers' => (int) $row->customers,
                'periods' => self::followCohort($companies, $cohortMonth, $size, $today, $coverage),
            ];
        }

        return [
            'cohorts' => $cohorts,
            'horizon' => self::HORIZON_MONTHS,
            'coverage' => $coverage,
            'basis' => 'Membership is read from the date Odoo records as the customer\'s first contract. Retention is read from what this platform observed at each month end, so a month before observation began is reported as unobserved rather than as nought.',
            'basis_ar' => 'تُقرأ عضوية الفوج من التاريخ الذي يسجّله أودو لأول عقد للعميل. أما الاحتفاظ فيُقرأ مما لاحظته هذه المنصة في نهاية كل شهر، لذلك يُعرض أي شهر سابق لبدء الملاحظة على أنه غير ملاحَظ لا على أنه احتفاظ صفري.',
        ];
    }

    /**
     * How many of one cohort were still billing at each month end this platform observed.
     *
     * @param  list<int>  $companies
     * @param  array<string, mixed>  $coverage
     * @return list<array{month: string, offset: int, observed: bool, still_billing: ?int, retention_percent: ?string}>
     */
    private static function followCohort(array $companies, string $cohortMonth, int $size, CarbonImmutable $today, array $coverage): array
    {
        $start = CarbonImmutable::parse($cohortMonth.'-01');
        $observedFrom = $coverage['from'] === null ? null : CarbonImmutable::parse((string) $coverage['from']);
        $periods = [];

        for ($offset = 0; $offset <= self::HORIZON_MONTHS; $offset++) {
            $monthEnd = $start->addMonths($offset)->endOfMonth()->startOfDay();

            if ($monthEnd->greaterThan($today)) {
                break;
            }

            $observed = $observedFrom !== null && ! $monthEnd->lessThan($observedFrom);
            $billing = $observed ? self::billingAt($companies, $cohortMonth, $monthEnd->toDateString()) : null;

            $periods[] = [
                'month' => $start->addMonths($offset)->format('Y-m'),
                'offset' => $offset,
                'observed' => $observed,
                'still_billing' => $billing,
                'retention_percent' => $billing === null || $size === 0
                    ? null
                    : (string) BigDecimal::of($billing)
                        ->multipliedBy(100)
                        ->dividedBy(BigDecimal::of($size), 1, RoundingMode::HalfUp),
            ];
        }

        return $periods;
    }

    /**
     * How many of a cohort's subscriptions were billing as at one day, from the observations.
     *
     * The latest observation on or before the day, per subscription, filtered to the cohort and to
     * a billing stage with a recorded amount. Written as one statement because `distinct on` is
     * what makes it one: a correlated subquery per subscription would be a query per contract per
     * month end.
     *
     * @param  list<int>  $companies
     */
    private static function billingAt(array $companies, string $cohortMonth, string $asOf): int
    {
        $billing = implode(', ', array_fill(0, count(SubscriptionState::BILLING), '?'));
        $companyPlaceholders = implode(', ', array_fill(0, count($companies), '?'));

        $row = DB::selectOne(
            <<<SQL
            select count(*) as billing
              from (
                select distinct on (o.sales_order_id)
                       o.sales_order_id, o.subscription_state, o.recurring_monthly
                  from subscription_observations o
                  join sales_orders so on so.id = o.sales_order_id
                 where o.company_id in ({$companyPlaceholders})
                   and o.observed_on <= ?
                   and to_char(date_trunc('month', coalesce(so.first_contract_date, so.subscription_start_date)), 'YYYY-MM') = ?
                 order by o.sales_order_id, o.observed_on desc, o.id desc
              ) as latest
             where latest.subscription_state in ({$billing})
               and latest.recurring_monthly is not null
            SQL,
            [...array_map('intval', $companies), $asOf, $cohortMonth, ...SubscriptionState::BILLING],
        );

        return (int) ($row->billing ?? 0);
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
            ->where('is_subscription', true)
            ->whereNotNull('subscription_end_date')
            ->whereNotNull(DB::raw('coalesce(subscription_start_date, first_contract_date)'))
            ->where('subscription_end_date', '>=', DB::raw('coalesce(subscription_start_date, first_contract_date)'))
            ->first();

        $running = DB::table('sales_orders')
            ->selectRaw('count(*) as subscriptions')
            ->selectRaw('avg('.BusinessTime::todaySql().' - coalesce(subscription_start_date, first_contract_date)) as mean_days')
            ->whereIn('company_id', $companies)
            ->whereNull('removed_at')
            ->where('is_subscription', true)
            ->whereIn('subscription_state', SubscriptionState::LIVE)
            ->whereNotNull(DB::raw('coalesce(subscription_start_date, first_contract_date)'))
            ->first();

        return [
            /*
             * Completed lifetimes: contracts Odoo records both a start and an end for. The only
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
            'basis' => 'Read from the start and end dates Odoo records, not from this platform\'s observations. Completed and running lifetimes are reported apart because averaging them together understates the answer by however many contracts are still open.',
            'basis_ar' => 'مقروء من تاريخَي البدء والانتهاء اللذين يسجّلهما أودو، لا من ملاحظات هذه المنصة. وتُعرض الأعمار المنتهية والجارية منفصلةً لأن حساب متوسط واحد لهما معاً يقلّل من الإجابة بمقدار عدد العقود التي ما تزال مفتوحة.',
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
        $merged = ['from' => null, 'to' => null, 'days_observed' => 0, 'span_days' => 0, 'gap_days' => 0, 'subscriptions_last_seen' => 0];

        foreach ($connections as $connectionId) {
            $one = SubscriptionCoverage::forConnection((int) $connectionId);

            if ($one['from'] === null) {
                continue;
            }

            $merged['from'] = $merged['from'] === null ? $one['from'] : min($merged['from'], $one['from']);
            $merged['to'] = $merged['to'] === null ? $one['to'] : max($merged['to'], $one['to']);
            $merged['days_observed'] = max($merged['days_observed'], $one['days_observed']);
            $merged['span_days'] = max($merged['span_days'], $one['span_days']);
            $merged['gap_days'] = max($merged['gap_days'], $one['gap_days']);
            $merged['subscriptions_last_seen'] += $one['subscriptions_last_seen'];
        }

        return $merged;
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
