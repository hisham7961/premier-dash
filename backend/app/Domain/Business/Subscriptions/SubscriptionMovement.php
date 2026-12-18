<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Kpi\MetricContext;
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
        ];

        $counts = ['opening' => 0, 'closing' => 0, 'new' => 0, 'expanded' => 0, 'contracted' => 0, 'churned' => 0, 'unchanged' => 0];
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
                $customers['opening'][(int) $before['customer']] = true;
            }

            if ($isBilling) {
                $totals['closing'] = $totals['closing']->plus($amountAfter);
                $counts['closing']++;
                $customers['closing'][(int) $after['customer']] = true;
            }

            if (! $wasBilling && $isBilling) {
                $totals['new'] = $totals['new']->plus($amountAfter);
                $counts['new']++;

                continue;
            }

            if ($wasBilling && ! $isBilling) {
                $totals['churned'] = $totals['churned']->plus($amountBefore);
                $counts['churned']++;
                $customers['churned'][(int) $before['customer']] = true;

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
            'expansion' => $totals['expansion']->toResponseString(),
            'contraction' => $totals['contraction']->toResponseString(),
            'churned' => $totals['churned']->toResponseString(),
            'reconciles' => $reconciles,
            'counts' => [
                ...$counts,
                'customers_opening' => count($customers['opening']),
                'customers_closing' => count($customers['closing']),
                'customers_churned' => count($customers['churned']),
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
        $dates = self::observedDates($companies, $from, $range->endDate(), $grain);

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
     * The dates to sample: the last observation inside each bucket of the grain.
     *
     * @param  list<int>  $companies
     * @return list<string>
     */
    private static function observedDates(array $companies, string $from, string $to, string $grain): array
    {
        if ($companies === []) {
            return [];
        }

        $observed = DB::table('subscription_observations')
            ->whereIn('company_id', $companies)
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
     * @param  array<string, array<int, true>>  $customers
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
            'customer_churn' => $openingCustomers === 0
                ? null
                : $percent(
                    BigDecimal::of(count($customers['churned'])),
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
     * directly.
     *
     * @param  list<int>  $companies
     * @return array<int, array{billing: bool, amount: string, currency: string, customer: ?int, plan: ?int, cycle: ?string, state: ?string}>
     */
    private function snapshot(array $companies, string $onDate): array
    {
        if ($companies === []) {
            return [];
        }

        $rows = DB::table('subscription_observations')
            ->selectRaw('distinct on (sales_order_id) sales_order_id, subscription_state, recurring_monthly, currency_code, commercial_partner_odoo_id, subscription_plan_odoo_id, billing_cycle_key, observed_on')
            ->whereIn('company_id', $companies)
            ->where('observed_on', '<=', $onDate)
            ->orderByRaw('sales_order_id, observed_on desc, id desc')
            ->get();

        $snapshot = [];

        foreach ($rows as $row) {
            $billing = in_array((string) $row->subscription_state, SubscriptionState::BILLING, true)
                && $row->recurring_monthly !== null;

            $snapshot[(int) $row->sales_order_id] = [
                'billing' => $billing,
                'amount' => (string) ($row->recurring_monthly ?? '0'),
                'currency' => (string) ($row->currency_code ?? ''),
                'customer' => $row->commercial_partner_odoo_id === null ? null : (int) $row->commercial_partner_odoo_id,
                'plan' => $row->subscription_plan_odoo_id === null ? null : (int) $row->subscription_plan_odoo_id,
                'cycle' => $row->billing_cycle_key === null ? null : (string) $row->billing_cycle_key,
                'state' => $row->subscription_state === null ? null : (string) $row->subscription_state,
            ];
        }

        return $snapshot;
    }

    /**
     * @param  array{amount: string, currency: string}  $observation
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
