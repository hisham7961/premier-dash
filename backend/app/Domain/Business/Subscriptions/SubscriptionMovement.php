<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The recurring-revenue bridge: how a book of subscriptions got from one month's figure to another.
 *
 * V3 §17 asks for new recurring revenue, expansion, contraction, churned recurring revenue,
 * customer churn, revenue churn, net revenue retention and gross revenue retention. All eight are
 * the same calculation seen from different sides, and all eight need two measurements of the same
 * contract. Odoo supplies one — see `SubscriptionObserver` for why this platform records its own.
 *
 * ## The identity this class guarantees
 *
 *     closing = opening + new + expansion − contraction − churned
 *
 * It is asserted, not assumed: `reconciles()` recomputes it from the published components, and
 * `SubscriptionMovementTest` fails if the five parts do not add to the two ends. A bridge whose
 * parts do not reconcile is worse than no bridge, because each part looks reasonable alone.
 *
 * ## What each part means, exactly
 *
 * A subscription is *billing* at a moment when its last observation on or before that moment put
 * it in a `SubscriptionState::BILLING` stage with an amount recorded. Then:
 *
 * - **new** — not billing at the opening, billing at the close. Its closing amount is new
 *   recurring revenue. This includes a contract signed years ago that only started billing in this
 *   window, which is correct: new *revenue* is not the same as a new *customer*.
 * - **expansion** — billing at both ends, closing amount greater. The increase only.
 * - **contraction** — billing at both ends, closing amount smaller. The decrease only, published
 *   as a positive number that is subtracted.
 * - **churned** — billing at the opening, not billing at the close. Its opening amount.
 * - **opening / closing** — the sums of the amounts of those billing at each end.
 *
 * A subscription paused and resumed inside one window is neither churn nor new: it is billing at
 * both ends, and the bridge reports what actually changed between the two dates it was asked
 * about. Intra-period movement is a different question and is not claimed here.
 *
 * ## One exchange rate, deliberately
 *
 * Both ends are converted at the **closing** date's rate. Converting each end at its own rate would
 * put currency movement into the bridge, where it would read as expansion or contraction of
 * contracts nobody renegotiated — a dirham plan is worth 2% more in dinars after a 2% move and not
 * one fils more per month to the customer. The figure therefore measures contractual change at one
 * rate, and says so in its own basis rather than leaving a reader to discover it.
 */
final class SubscriptionMovement
{
    /** Beyond this a growth line is a texture rather than a series of measurements. */
    private const MAX_POINTS = 60;

    public function __construct(
        private readonly CurrencyConverter $converter,
    ) {}

    public static function make(): self
    {
        return new self(CurrencyConverter::make());
    }

    /**
     * The bridge for one period, in the context's reporting currency.
     *
     * @return array{
     *     available: bool,
     *     reason: ?string,
     *     coverage: array<string, mixed>,
     *     currency: string,
     *     opening: ?string,
     *     closing: ?string,
     *     new: ?string,
     *     expansion: ?string,
     *     contraction: ?string,
     *     churned: ?string,
     *     reconciles: bool,
     *     counts: array<string, int>,
     *     rates: array<string, ?string>,
     *     unconvertible: list<array{currency: string, subscriptions: int}>,
     *     basis: string,
     *     basis_ar: string,
     * }
     */
    public function bridge(MetricContext $context, DateRange $range): array
    {
        $companies = $context->companyIds;
        $connections = self::connectionsOf($companies);
        $coverage = SubscriptionCoverage::forRange($range, $connections);
        $currency = $context->reportingCurrency;

        if ($coverage['state'] === 'not_covered') {
            return self::refusal($coverage, $currency);
        }

        // The window actually measured: never earlier than the first observation, because there is
        // no measurement there to compare against.
        $from = max($range->startDate(), (string) $coverage['observed_from']);
        $to = $range->endDate();

        $opening = $this->snapshot($companies, $from);
        $closing = $this->snapshot($companies, $to);

        $totals = [
            'opening' => Money::zero($currency),
            'closing' => Money::zero($currency),
            'new' => Money::zero($currency),
            'expansion' => Money::zero($currency),
            'contraction' => Money::zero($currency),
            'churned' => Money::zero($currency),
            /*
             * How much of `new` is this platform meeting an existing contract for the first time.
             *
             * A component OF `new`, not a sixth term: the identity above still reconciles, and
             * this says how much of one of its terms is growth and how much is first contact.
             * The observer has recorded `first_sighting` since V3 and the bridge never read it,
             * so a scope opening on the first day of mirroring reported the whole existing book
             * as new recurring revenue.
             *
             * The discriminator is NOT `first_sighting` on its own, which is what
             * `docs/v3/SUBSCRIPTION_INTELLIGENCE.md` prescribed: a contract genuinely signed
             * inside the window is a first sighting too, and excluding it would understate real
             * growth. It is a first sighting whose contract STARTED before the window — Odoo's
             * own `first_contract_date`, falling back to `subscription_start_date`. A contract
             * with neither date recorded counts as newly observed rather than as growth, because
             * a first sighting with no evidence of when it began is not evidence of growth.
             */
            'newly_observed' => Money::zero($currency),
        ];

        $counts = ['opening' => 0, 'closing' => 0, 'new' => 0, 'newly_observed' => 0, 'expanded' => 0, 'contracted' => 0, 'churned' => 0, 'unchanged' => 0, 'renewed' => 0];
        $startedBefore = self::contractsStartedBefore($companies, $from);
        $unconvertible = [];
        $customers = ['opening' => [], 'closing' => [], 'churned' => []];

        foreach (array_keys($opening + $closing) as $orderId) {
            $before = $opening[$orderId] ?? null;
            $after = $closing[$orderId] ?? null;

            $wasBilling = $before !== null && $before['billing'];
            $isBilling = $after !== null && $after['billing'];

            if (! $wasBilling && ! $isBilling) {
                continue;
            }

            try {
                $amountBefore = $wasBilling ? $this->inReporting($before, $currency, $to) : Money::zero($currency);
                $amountAfter = $isBilling ? $this->inReporting($after, $currency, $to) : Money::zero($currency);
            } catch (MissingExchangeRateException) {
                $missing = (string) (($after ?? $before)['currency'] ?? 'unknown');
                $unconvertible[$missing] = ($unconvertible[$missing] ?? 0) + 1;

                continue;
            }

            if ($wasBilling) {
                $totals['opening'] = $totals['opening']->plus($amountBefore);
                $counts['opening']++;
                if ($before['customer'] !== null) {
                    $customers['opening'][$before['customer']] = true;
                }
            }

            if ($isBilling) {
                $totals['closing'] = $totals['closing']->plus($amountAfter);
                $counts['closing']++;
                if ($after['customer'] !== null) {
                    $customers['closing'][$after['customer']] = true;
                }
            }

            if (! $wasBilling && $isBilling) {
                $totals['new'] = $totals['new']->plus($amountAfter);
                $counts['new']++;

                // First contact with a contract that was already running, rather than growth.
                if ($after['first_sighting'] && ($startedBefore[$orderId] ?? true)) {
                    $totals['newly_observed'] = $totals['newly_observed']->plus($amountAfter);
                    $counts['newly_observed']++;
                }

                continue;
            }

            if ($wasBilling && ! $isBilling) {
                $totals['churned'] = $totals['churned']->plus($amountBefore);
                $counts['churned']++;

                /*
                 * How much of that churn is a renewal rather than a departure.
                 *
                 * Odoo moves a renewed order to `5_renewed` and writes the revenue onto a
                 * SUCCESSOR order, and this mirror holds no link between the two — `ModelRegistry`
                 * governs which fields are read and the successor id is not among them. So the
                 * bridge cannot tell revenue that MOVED from revenue that LEFT, and books the
                 * whole of a renewed contract as churn when only the difference between the two
                 * contracts is real change.
                 *
                 * The count is published so the reader can see the cause, and
                 * `ChurnRising::limitations()` and `RecurringRevenueShift::limitations()` say it
                 * in words. Netting it off properly needs the successor id mirrored first, and
                 * suppressing the four rates outright — which the review proposed — removes four
                 * headline figures and is the owner's decision, not a remediation's.
                 */
                if (($after['state'] ?? $before['state']) === SubscriptionState::RENEWED) {
                    $counts['renewed']++;
                }
                if ($before['customer'] !== null) {
                    $customers['churned'][$before['customer']] = true;
                }

                continue;
            }

            $delta = $amountAfter->minus($amountBefore);

            if ($delta->isPositive()) {
                $totals['expansion'] = $totals['expansion']->plus($delta);
                $counts['expanded']++;
            } elseif ($delta->isNegative()) {
                $totals['contraction'] = $totals['contraction']->plus($delta->abs());
                $counts['contracted']++;
            } else {
                $counts['unchanged']++;
            }
        }

        $reconciles = $totals['opening']
            ->plus($totals['new'])
            ->plus($totals['expansion'])
            ->minus($totals['contraction'])
            ->minus($totals['churned'])
            ->compareTo($totals['closing']) === 0;

        return [
            'available' => true,
            'reason' => null,
            'coverage' => $coverage,
            'currency' => $currency,
            'measured_from' => $from,
            'measured_to' => $to,
            'opening' => $totals['opening']->toResponseString(),
            'closing' => $totals['closing']->toResponseString(),
            'new' => $totals['new']->toResponseString(),
            // Inside `new`, not beside it: `opening + new + expansion − contraction − churned`
            // still reconciles to `closing`. See the note where this is accumulated.
            'newly_observed' => $totals['newly_observed']->toResponseString(),
            'expansion' => $totals['expansion']->toResponseString(),
            'contraction' => $totals['contraction']->toResponseString(),
            'churned' => $totals['churned']->toResponseString(),
            'reconciles' => $reconciles,
            'counts' => [
                ...$counts,
                'customers_opening' => count($customers['opening']),
                'customers_closing' => count($customers['closing']),
                /*
                 * Renamed to what it measures. `customers_churned` read as "customers who left"
                 * and counted customers holding at least one churned contract, which includes
                 * customers who are still paying for another one — the same mismatch that made
                 * `rates.customer_churn` overstate. Publishing both and naming each is better
                 * than publishing one under the other's name.
                 */
                'customers_with_a_churned_contract' => count($customers['churned']),
                'customers_lost' => count(array_diff_key($customers['opening'], $customers['closing'])),
            ],
            'rates' => $this->retention($totals, $customers),
            'unconvertible' => self::listUnconvertible($unconvertible),
            'basis' => 'Measured from what this platform observed on '.$from.' and on '.$to
                .', both converted at the closing date\'s exchange rate so that currency movement is not reported as expansion.',
            'basis_ar' => 'مقيس مما لاحظته هذه المنصة في '.$from.' وفي '.$to
                .'، وكلاهما محوَّل بسعر الصرف في تاريخ الإقفال حتى لا يُعرض تحرّك العملة على أنه توسّع.',
        ];
    }

    /**
     * The book of recurring revenue as it was observed, point by point — V3 §45's growth chart.
     *
     * Every point is a date this platform actually looked, never a date interpolated between two
     * that it did. Odoo keeps no history of what a subscription was worth, so a smooth line
     * through a month nobody observed would be a drawing of data that does not exist; the series
     * therefore carries only observed dates, and the chart leaves the space between them empty.
     *
     * One point per bucket of the grain, taken at the LAST observation inside it, because a book
     * of subscriptions is a balance and the figure for a month is what it stood at when the month
     * ended, not an average of the days in it.
     *
     * Converted at each point's own rate, unlike the bridge. A bridge measures contractual change
     * and so holds the rate still; a growth line measures what the book was worth at the time, and
     * what it was worth in March is March's rate. The two answer different questions and the basis
     * of each says which.
     *
     * @return array{
     *     available: bool,
     *     reason: ?string,
     *     coverage: array<string, mixed>,
     *     currency: string,
     *     grain: string,
     *     points: list<array{on: string, amount: ?string, subscriptions: int, customers: int}>,
     *     unconvertible: list<array{currency: string, subscriptions: int}>,
     *     basis: string,
     *     basis_ar: string,
     * }
     */
    public function series(MetricContext $context, DateRange $range, string $grain = 'month'): array
    {
        $companies = $context->companyIds;
        $connections = self::connectionsOf($companies);
        $coverage = SubscriptionCoverage::forRange($range, $connections);
        $currency = $context->reportingCurrency;

        if ($coverage['state'] === 'not_covered') {
            return [
                'available' => false,
                'reason' => $coverage['reason'],
                'coverage' => $coverage,
                'currency' => $currency,
                'grain' => $grain,
                'points' => [],
                'unconvertible' => [],
                'basis' => (string) $coverage['detail'],
                'basis_ar' => (string) $coverage['detail_ar'],
            ];
        }

        $from = max($range->startDate(), (string) $coverage['observed_from']);
        $dates = self::observedDates($connections, $from, $range->endDate(), $grain);

        $points = [];
        $unconvertible = [];

        foreach ($dates as $onDate) {
            $book = Money::zero($currency);
            $subscriptions = 0;
            $customers = [];
            $readable = true;

            foreach ($this->snapshot($companies, $onDate) as $observation) {
                if (! $observation['billing']) {
                    continue;
                }

                $subscriptions++;

                if ($observation['customer'] !== null) {
                    // Keyed on the identity token, so two accounts' partners of the same id are
                    // two customers on the growth line as well as in the bridge.
                    $customers[$observation['customer']] = true;
                }

                try {
                    $book = $book->plus($this->inReporting($observation, $currency, $onDate));
                } catch (MissingExchangeRateException) {
                    // One unconvertible contract makes the point's total wrong by that contract's
                    // whole amount, so the point reports no figure rather than a short one.
                    $readable = false;
                    $code = $observation['currency'] === '' ? 'unknown' : $observation['currency'];
                    $unconvertible[$code] = ($unconvertible[$code] ?? 0) + 1;
                }
            }

            $points[] = [
                'on' => $onDate,
                'amount' => $readable ? $book->toResponseString() : null,
                'subscriptions' => $subscriptions,
                'customers' => count($customers),
            ];
        }

        return [
            'available' => $points !== [],
            'reason' => $points === [] ? 'no_observation_in_range' : null,
            'coverage' => $coverage,
            'currency' => $currency,
            'grain' => $grain,
            'points' => $points,
            'unconvertible' => self::listUnconvertible($unconvertible),
            'basis' => 'Each point is the book of billing subscriptions as this platform observed it on that date, '
                .'converted at that date\'s exchange rate. Dates nobody observed are absent rather than drawn.',
            'basis_ar' => 'كل نقطة هي دفتر الاشتراكات المُفوترة كما لاحظته هذه المنصة في ذلك التاريخ، '
                .'محوَّلًا بسعر الصرف في التاريخ نفسه. والتواريخ التي لم يلاحظها أحد غائبة لا مرسومة.',
        ];
    }

    /**
     * The dates to sample: the last date the observer RAN inside each bucket of the grain.
     *
     * The run log and not the change log, and the distinction is the whole of §45's caption.
     * `subscription_observations` holds a row only where a subscription's measurable state
     * DIFFERED from the last one recorded for it — the migration's own docblock says so — so a
     * month in which the observer ran on all thirty days and found a stable book writes no row
     * at all. Sampled from that table, the healthiest and most stable book draws the emptiest
     * chart, under a basis line telling the reader that the missing months were never observed.
     * It is the exact inversion of the one distinction `SubscriptionCoverage` exists to keep.
     *
     * `subscription_observation_runs` is the table written on every run whether or not anything
     * changed, which is why it exists. `snapshot()` then resolves each of those dates to the
     * latest observation on or before it, so a point is still a measurement and not an
     * interpolation: the figure drawn for a stable month is the figure the last measurement
     * recorded, which is what the book stood at.
     *
     * Keyed by CONNECTION rather than by company, because that is how the observer runs: it
     * reads every subscription order on the connection in one pass (`SubscriptionObserver`
     * filters `odoo_connection_id` and no company), so a run is a day on which every company on
     * that account was looked at. The runs table carries no company_id to filter on, and the
     * coverage record beside the series is per-connection for the same reason, so the point
     * grain and the caption agree.
     *
     * @param  list<int>  $connections
     * @return list<string>
     */
    private static function observedDates(array $connections, string $from, string $to, string $grain): array
    {
        if ($connections === []) {
            return [];
        }

        $observed = DB::table('subscription_observation_runs')
            ->whereIn('odoo_connection_id', $connections)
            ->whereBetween('observed_on', [$from, $to])
            ->distinct()
            ->orderBy('observed_on')
            ->pluck('observed_on')
            ->map(static fn ($date): string => CarbonImmutable::parse((string) $date)->toDateString())
            ->all();

        $buckets = [];

        foreach ($observed as $date) {
            $buckets[self::bucketOf($date, $grain)] = $date;
        }

        $dates = array_values($buckets);

        // A chart that cannot be read is not a more honest chart. Where a grain produces more
        // points than one, the most recent are kept: the near past is what a reader is asking about.
        return count($dates) > self::MAX_POINTS ? array_slice($dates, -self::MAX_POINTS) : $dates;
    }

    private static function bucketOf(string $date, string $grain): string
    {
        $moment = CarbonImmutable::parse($date);

        return match ($grain) {
            'day' => $moment->toDateString(),
            'week' => $moment->startOfWeek()->toDateString(),
            'quarter' => $moment->year.'-Q'.$moment->quarter,
            'year' => (string) $moment->year,
            default => $moment->format('Y-m'),
        };
    }

    /**
     * The four §17 rates, each null where its denominator is nought rather than reported as a
     * hundred per cent of nothing.
     *
     * @param  array<string, Money>  $totals
     * @param  array<string, array<string, true>>  $customers
     * @return array<string, ?string>
     */
    private function retention(array $totals, array $customers): array
    {
        $opening = $totals['opening']->amount;
        $openingCustomers = count($customers['opening']);

        $percent = static function (BigDecimal $numerator, BigDecimal $denominator): ?string {
            if ($denominator->isZero()) {
                return null;
            }

            return (string) $numerator
                ->multipliedBy(100)
                ->dividedBy($denominator, 2, RoundingMode::HalfUp);
        };

        return [
            /*
             * Gross revenue retention counts only what was lost: churn and contraction against the
             * opening book, never above 100%. Net adds expansion back, and may exceed 100% — which
             * is the single most useful fact a subscription business has about itself, and the
             * reason the two are published separately rather than as one "retention".
             */
            'gross_revenue_retention' => $percent(
                $opening->minus($totals['churned']->amount)->minus($totals['contraction']->amount),
                $opening,
            ),
            'net_revenue_retention' => $percent(
                $opening
                    ->minus($totals['churned']->amount)
                    ->minus($totals['contraction']->amount)
                    ->plus($totals['expansion']->amount),
                $opening,
            ),
            'revenue_churn' => $percent($totals['churned']->amount, $opening),
            /*
             * Customers at the opening who are not billing at the close, over the customers at
             * the opening. One population, measured twice.
             *
             * The numerator used to be `count($customers['churned'])` — the customers holding at
             * least one churned CONTRACT — against a denominator of the customers BILLING at the
             * opening. Two different populations, so a customer who cancelled one of three
             * contracts and went on paying for the other two counted as churned, and the rate
             * overstated. The set that makes it right was already being computed and never read.
             *
             * `counts.customers_with_a_churned_contract` is still published beside it, under the
             * name of what it actually measures: both figures are useful and neither is the
             * other.
             */
            'customer_churn' => $openingCustomers === 0
                ? null
                : $percent(
                    BigDecimal::of(count(array_diff_key($customers['opening'], $customers['closing']))),
                    BigDecimal::of($openingCustomers),
                ),
        ];
    }

    /**
     * Each subscription's measurable state as at one day: the last observation on or before it.
     *
     * `distinct on` is PostgreSQL's own answer to "the latest row per group" and is the reason this
     * is one query rather than a correlated subquery per subscription. The company filter is
     * applied here rather than relied upon from a model scope, because this reads the table
     * directly — and for the same reason the order is joined back in: `PresentInOdooScope` is
     * honoured by the Eloquent path and this is not the Eloquent path, so the one fact the
     * observations cannot carry (that Odoo no longer has the order) has to be read from beside
     * them. See the note at `$goneFromOdoo`.
     *
     * @param  list<int>  $companies
     * @return array<int, array{billing: bool, amount: string, currency: string, customer: ?string, company: int, plan: ?int, cycle: ?string, state: ?string, first_sighting: bool}>
     */
    private function snapshot(array $companies, string $onDate): array
    {
        if ($companies === []) {
            return [];
        }

        $zone = BusinessTime::zone();

        $rows = DB::table('subscription_observations as o')
            ->selectRaw('distinct on (o.sales_order_id) o.sales_order_id, o.odoo_connection_id, o.company_id, o.subscription_state, o.recurring_monthly, o.currency_code, o.commercial_partner_odoo_id, o.subscription_plan_odoo_id, o.billing_cycle_key, o.first_sighting, o.observed_on')
            /*
             * The day Odoo stopped holding the order, as a business-local date.
             *
             * `removed_at` is a `timestamptz` set by reconciliation, so one conversion into the
             * business zone is all it takes — `BusinessTime::localDate()` is written for the
             * mirror's naive `timestamp` columns and would move the instant the wrong way.
             */
            ->selectRaw("(so.removed_at at time zone '{$zone}')::date as removed_on")
            ->join('sales_orders as so', 'so.id', '=', 'o.sales_order_id')
            ->whereIn('o.company_id', $companies)
            ->where('o.observed_on', '<=', $onDate)
            ->orderByRaw('o.sales_order_id, o.observed_on desc, o.id desc')
            ->get();

        $snapshot = [];

        foreach ($rows as $row) {
            /*
             * A contract Odoo no longer has is not billing, from the day the mirror found that
             * out.
             *
             * The observer writes a row only for a subscription it can still see
             * (`SubscriptionObserver` selects `removed_at is null`), so a deleted or de-flagged
             * order produces no further observation and the last one it did produce — a billing
             * stage, with an amount — was served here for ever. Recurring revenue was overstated
             * by that amount permanently, and because the contract never left the book it never
             * appeared as churn either, so the bridge understated churn by exactly as much and
             * the Reports Centre's `recurring_revenue`, which does exclude a removed order
             * (`FactSource`), printed a different figure for the same words.
             *
             * Not a filter on the query, which is the cheap version of this and is wrong: it
             * would take the contract out of the OPENING snapshot too, so a deletion would
             * silently rewrite the history of a month in which Odoo did hold the order, and the
             * churn would vanish instead of being reported. `removed_at` is a measurement with a
             * date on it — the day reconciliation looked and could not find the order — so it is
             * applied from that date and not before it.
             *
             * What this does NOT reach: an order whose `is_subscription` flag Odoo stops
             * returning. That is the same silence with no date attached to it, and inventing one
             * here would be worse than the defect. The fix for it belongs in the observer, which
             * can record a terminal observation on the day it sees the flag go.
             */
            $goneFromOdoo = $row->removed_on !== null
                && CarbonImmutable::parse((string) $row->removed_on)->toDateString() <= $onDate;

            $billing = ! $goneFromOdoo
                && in_array((string) $row->subscription_state, SubscriptionState::BILLING, true)
                && $row->recurring_monthly !== null;

            $snapshot[(int) $row->sales_order_id] = [
                'billing' => $billing,
                'amount' => (string) ($row->recurring_monthly ?? '0'),
                'currency' => (string) ($row->currency_code ?? ''),
                /*
                 * The counterparty identity: the account and the commercial partner, as the
                 * token the rest of the platform keys a customer on.
                 *
                 * `(int) $row->commercial_partner_odoo_id` was two bugs in one cast. Across two
                 * accounts it merged their partners of the same id into one customer, so
                 * `subscribed_customers` read 1 over two and ARPA came out at exactly twice the
                 * truth. And `(int) null === 0`, so every contract whose partner Odoo never
                 * wrote landed in bucket 0 and the whole set counted as one customer — which is
                 * wrong on a single connection too. Null stays null here and is skipped at the
                 * count rather than bucketed.
                 */
                'customer' => $row->commercial_partner_odoo_id === null
                    ? null
                    : (int) $row->odoo_connection_id.CounterpartyKey::SEPARATOR.(int) $row->commercial_partner_odoo_id,
                // The company the contract belongs to, so its currency converts at the rate its
                // own Odoo account published — see `inReporting()`.
                'company' => (int) $row->company_id,
                // Whether this is the first measurement this platform ever took of the contract,
                // which `bridge()` publishes as `newly_observed` rather than as growth.
                'first_sighting' => (bool) $row->first_sighting,
                'plan' => $row->subscription_plan_odoo_id === null ? null : (int) $row->subscription_plan_odoo_id,
                'cycle' => $row->billing_cycle_key === null ? null : (string) $row->billing_cycle_key,
                'state' => $row->subscription_state === null ? null : (string) $row->subscription_state,
            ];
        }

        return $snapshot;
    }

    /**
     * One observation in the reporting currency, at the rate ITS OWN Odoo account published.
     *
     * The company is not decoration. `CurrencyConverter` resolves the connection from it and the
     * company's own base currency through it; called with neither, the converter fell back to
     * reading every connected account's rate rows, so a contract in one account could be
     * converted at a rate the other account published for the same day and currency — and a rate
     * is a financial fact about one business. `RenewalSchedule` and the SQL engine already pass
     * it; this was the one caller that did not.
     *
     * @param  array{amount: string, currency: string, company: int}  $observation
     *
     * @throws MissingExchangeRateException
     */
    private function inReporting(array $observation, string $currency, string $onDate): Money
    {
        if ($observation['currency'] === '') {
            // An observation with no currency cannot be converted and must not be assumed to be
            // in the reporting currency: the amount would be wrong by the whole exchange rate.
            throw new MissingExchangeRateException('unknown', $currency, $onDate);
        }

        return $this->converter->convertRaw(
            $observation['amount'],
            $observation['currency'],
            $currency,
            CarbonImmutable::parse($onDate),
            $observation['company'],
        );
    }

    /**
     * @param  array<string, int>  $missing
     * @return list<array{currency: string, subscriptions: int}>
     */
    private static function listUnconvertible(array $missing): array
    {
        $out = [];

        foreach ($missing as $currency => $count) {
            $out[] = ['currency' => $currency, 'subscriptions' => $count];
        }

        return $out;
    }

    /**
     * Which subscription contracts were already running before a date, by local order id.
     *
     * True where Odoo's own contract start — `first_contract_date`, or `subscription_start_date`
     * where that is absent — is strictly before the window. ABSENT where neither date is
     * recorded, and the caller reads an absent entry as "already running": a first sighting with
     * no start date on it is not evidence that anything was signed inside the window.
     *
     * Keyed on `sales_orders.id`, the Premier primary key, which is what
     * `subscription_observations.sales_order_id` points at — so no Odoo id is compared here and
     * there is nothing for two accounts to collide on.
     *
     * @param  list<int>  $companies
     * @return array<int, bool>
     */
    private static function contractsStartedBefore(array $companies, string $date): array
    {
        if ($companies === []) {
            return [];
        }

        return DB::table('sales_orders')
            ->whereIn('company_id', $companies)
            ->where('is_subscription', true)
            ->whereNotNull(DB::raw('coalesce(first_contract_date, subscription_start_date)'))
            ->selectRaw('id, coalesce(first_contract_date, subscription_start_date) < ?::date as started_before', [$date])
            ->pluck('started_before', 'id')
            ->map(static fn ($value): bool => (bool) $value)
            ->all();
    }

    /**
     * The connections the companies in scope belong to.
     *
     * @param  list<int>  $companies
     * @return list<int>
     */
    private static function connectionsOf(array $companies): array
    {
        if ($companies === []) {
            return [];
        }

        return DB::table('companies')
            ->whereIn('id', $companies)
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /** @param array<string, mixed> $coverage */
    private static function refusal(array $coverage, string $currency): array
    {
        return [
            'available' => false,
            'reason' => $coverage['reason'],
            'coverage' => $coverage,
            'currency' => $currency,
            'measured_from' => null,
            'measured_to' => null,
            'opening' => null,
            'closing' => null,
            'new' => null,
            'expansion' => null,
            'contraction' => null,
            'churned' => null,
            'reconciles' => false,
            'counts' => [],
            'rates' => [
                'gross_revenue_retention' => null,
                'net_revenue_retention' => null,
                'revenue_churn' => null,
                'customer_churn' => null,
            ],
            'unconvertible' => [],
            'basis' => (string) $coverage['detail'],
            'basis_ar' => (string) $coverage['detail_ar'],
        ];
    }
}
