<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\AccountsApart;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Domain\Support\ReadOnce;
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
     *     rates_withheld: bool,
     *     rates_reason: ?string,
     *     rates_reason_ar: ?string,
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

        /*
         * A period opens with what the day before it closed with, so that what changes on its first
         * day is a change of this period and not of none. Where nothing was observed before it, the
         * first observation is what there is to open with.
         */
        $openedOn = (string) $coverage['observed_from'] < $range->startDate()
            ? CarbonImmutable::parse($range->startDate())->subDay()->toDateString()
            : $from;

        // A period opens on the day the one before it closed on, and both are asked for side by side.
        $on = fn (string $day): array => ReadOnce::of('subscriptions of companies '.implode(',', $companies).' on '.$day, fn (): array => $this->snapshot($companies, $day));
        $opening = $on($openedOn);
        $closing = $on($to);

        if (($apart = self::apart([...$opening, ...$closing])) !== null) {
            return self::refusal(self::saying($coverage, $apart), $currency);
        }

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

        $counts = ['opening' => 0, 'closing' => 0, 'new' => 0, 'newly_observed' => 0, 'expanded' => 0, 'contracted' => 0, 'churned' => 0, 'unchanged' => 0, 'renewed' => 0, 'renewed_unlinked' => 0];
        $startedBefore = self::contractsStartedBefore($companies, $from);
        $unconvertible = [];
        $customers = ['opening' => [], 'closing' => [], 'churned' => []];
        $successors = $this->successors($opening, $closing, $currency, $to);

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
                /*
                 * A successor whose predecessor netted off against it is not new revenue: the
                 * money did not arrive, it moved. Its predecessor's branch below books the
                 * difference between the two contracts as expansion or contraction, so counting
                 * the whole of the successor here as well would double it.
                 *
                 * It is still in `closing`, which is accumulated above for everything billing at
                 * the close, so `opening + new + expansion − contraction − churned = closing`
                 * still holds: the predecessor's opening amount plus the delta is exactly the
                 * successor's closing amount.
                 */
                if (in_array($orderId, $successors, true)) {
                    continue;
                }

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
                /*
                 * Renewal is revenue that MOVED, not revenue that LEFT.
                 *
                 * Odoo's renewal flow does not extend the running order: it raises a successor,
                 * writes the revenue onto that and moves the predecessor to `5_renewed`, which is
                 * not a billing stage. Read as a departure, a month in which every contract was
                 * renewed and nothing was lost published revenue churn 100%, customer churn 100%
                 * and net revenue retention 0% — the maximum possible wrong value.
                 *
                 * `subscription_parent_odoo_id` is the link Odoo carries on the successor
                 * (`subscription_id`, "Parent Contract"), mirrored by
                 * `2026_12_26_090000_mirror_the_parent_contract_a_renewal_came_from`. Where it is
                 * present and the successor is billing at the close, only the DIFFERENCE between
                 * the two contracts is change: the pair is treated as one continuing contract.
                 *
                 * Where it is absent — a database without the Subscriptions app, an order
                 * mirrored before this release and not re-read, a renewal whose successor is not
                 * in the scope being measured — the whole amount is still booked as churn, which
                 * is what this did for every renewal before the link existed. That residue is
                 * counted as `renewed_unlinked` and disclosed in words by
                 * `ChurnRising::limitations()` and `RecurringRevenueShift::limitations()` — and,
                 * once it reaches a tenth of the contracts that closed, the four rates are
                 * withheld outright. See `rates()` for that threshold and whose decision it is.
                 */
                $successorId = $successors[$orderId] ?? null;

                if ($successorId !== null) {
                    $delta = $this->inReporting($closing[$successorId], $currency, $to)->minus($amountBefore);

                    if ($delta->isPositive()) {
                        $totals['expansion'] = $totals['expansion']->plus($delta);
                        $counts['expanded']++;
                    } elseif ($delta->isNegative()) {
                        $totals['contraction'] = $totals['contraction']->plus($delta->abs());
                        $counts['contracted']++;
                    } else {
                        $counts['unchanged']++;
                    }

                    $counts['renewed']++;

                    continue;
                }

                $totals['churned'] = $totals['churned']->plus($amountBefore);
                $counts['churned']++;

                if (($after['state'] ?? $before['state']) === SubscriptionState::RENEWED) {
                    $counts['renewed_unlinked']++;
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

        $incomplete = $unconvertible === [] ? null : self::shortOf($unconvertible);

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
            'currency_decimals' => CurrencyPrecision::for($currency),
            'measured_from' => $from,
            'opened_on' => $openedOn,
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
            ...$this->rates($totals, $customers, $counts),
            'unconvertible' => self::listUnconvertible($unconvertible),
            // Every amount and every rate above is short of those contracts, and says so.
            'is_complete' => $incomplete === null,
            'incomplete' => $incomplete['en'] ?? null,
            'incomplete_ar' => $incomplete['ar'] ?? null,
            'basis' => 'Measured from what this platform observed on '.PeriodName::day($openedOn, 'en').' and on '.PeriodName::day($to, 'en')
                .', both converted at the closing date\'s exchange rate so that currency movement is not reported as expansion.'
                .($incomplete === null ? '' : ' '.$incomplete['en']),
            'basis_ar' => 'مقيس مما لاحظته هذه المنصة في '.PeriodName::day($openedOn, 'ar').' وفي '.PeriodName::day($to, 'ar')
                .'، وكلاهما محوَّل بسعر الصرف في تاريخ الإقفال حتى لا يُعرض تحرّك العملة على أنه توسّع.'
                .($incomplete === null ? '' : ' '.$incomplete['ar']),
        ];
    }

    /**
     * @param  array<string, int>  $unconvertible
     * @return array{en: string, ar: string}
     */
    private static function shortOf(array $unconvertible): array
    {
        $contracts = array_sum($unconvertible);
        $currencies = array_keys($unconvertible);

        return [
            'en' => 'The amounts and the rates leave out '.($contracts === 1 ? 'one contract' : $contracts.' contracts').' in '.implode(', ', $currencies)
                .', for which no exchange rate was found.',
            'ar' => 'المبالغ والمعدّلات لا تشمل '.($contracts === 1 ? 'عقداً واحداً' : 'عقوداً عددها '.$contracts).' بعملة '.implode('، ', $currencies)
                .'، إذ لم يوجد سعر صرف لها.',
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
            return self::noSeries($coverage, $currency, $grain);
        }

        $from = max($range->startDate(), (string) $coverage['observed_from']);
        $dates = self::observedDates($connections, $from, $range->endDate(), $grain);

        $points = [];
        $unconvertible = [];
        $books = array_combine($dates, array_map(fn (string $onDate): array => $this->snapshot($companies, $onDate), $dates));

        if (($apart = self::apart(array_merge(...array_values($books)))) !== null) {
            return self::noSeries(self::saying($coverage, $apart), $currency, $grain);
        }

        foreach ($dates as $onDate) {
            $book = Money::zero($currency);
            $subscriptions = 0;
            $customers = [];
            $readable = true;

            foreach ($books[$onDate] as $observation) {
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
            'currency_decimals' => CurrencyPrecision::for($currency),
            'grain' => $grain,
            'points' => $points,
            'unconvertible' => self::listUnconvertible($unconvertible),
            'basis' => 'Each point is the book of billing subscriptions as this platform observed it on that date, '
                .'converted at that date\'s exchange rate. Dates nobody observed are absent rather than drawn.',
            'basis_ar' => 'كل نقطة هي دفتر الاشتراكات المُفوترة كما لاحظته هذه المنصة في ذلك التاريخ، '
                .'محوَّلاً بسعر الصرف في التاريخ نفسه. والتواريخ التي لم يلاحظها أحد غائبة لا مرسومة.',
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
     * Predecessor order id → the successor order that took over its revenue, where both convert.
     *
     * A pair is only a renewal for the bridge's purposes when every one of these holds:
     *
     * - the successor names the predecessor through Odoo's own `subscription_id` ("Parent
     *   Contract"), matched on `(connection, odoo id)` because an Odoo id names an order only
     *   inside one database;
     * - the predecessor was billing at the opening and is not billing at the close, and the last
     *   state observed for it is `5_renewed` — Odoo's own word for "a successor now carries this
     *   revenue". A predecessor that was paused or churned is not a renewal whatever links to it;
     * - the successor is billing at the close and was NOT billing at the opening. Where both were
     *   billing at the opening the book genuinely shrinks when the predecessor stops, and each
     *   contract's own movement is already measured;
     * - both amounts convert into the reporting currency. If either does not, the pair is left
     *   unpaired and falls through to the behaviour that was there before the link existed:
     *   churn for the predecessor, and the unconvertible successor counted and left out of the
     *   total. Netting against an amount that is not in `closing` would break the identity the
     *   bridge guarantees, and an identity that holds only when every rate is present is not one.
     *
     * Only ONE successor is taken per predecessor. Odoo's flow produces one, and taking two would
     * credit the same opening amount twice; a second is left to be reported as new revenue, which
     * is what an extra contract is.
     *
     * @param  array<int, array<string, mixed>>  $opening
     * @param  array<int, array<string, mixed>>  $closing
     * @return array<int, int>
     */
    private function successors(array $opening, array $closing, string $currency, string $to): array
    {
        $byKey = [];

        foreach ($opening as $orderId => $observation) {
            $byKey[(string) $observation['key']] = $orderId;
        }

        foreach ($closing as $orderId => $observation) {
            $byKey[(string) $observation['key']] = $orderId;
        }

        $pairs = [];

        foreach ($closing as $successorId => $successor) {
            if (! $successor['billing'] || $successor['parent_key'] === null) {
                continue;
            }

            if (($opening[$successorId]['billing'] ?? false) === true) {
                continue;
            }

            $predecessorId = $byKey[(string) $successor['parent_key']] ?? null;

            if ($predecessorId === null || isset($pairs[$predecessorId])) {
                continue;
            }

            $before = $opening[$predecessorId] ?? null;

            if ($before === null || ! $before['billing'] || ($closing[$predecessorId]['billing'] ?? false) === true) {
                continue;
            }

            $state = $closing[$predecessorId]['state'] ?? $before['state'];

            if ($state !== SubscriptionState::RENEWED) {
                continue;
            }

            try {
                $this->inReporting($before, $currency, $to);
                $this->inReporting($successor, $currency, $to);
            } catch (MissingExchangeRateException) {
                continue;
            }

            $pairs[$predecessorId] = $successorId;
        }

        return $pairs;
    }

    /**
     * The four §17 rates, published or withheld, with the reason beside them either way.
     *
     * **The owner's decision of 2026-12-19, on the board's recommendation.** A renewal whose
     * successor cannot be matched is still booked as churn (see `bridge()`), and the question put
     * to them was whether the existence of ANY such residue should empty the four rates. It should
     * not: on an account that does not use Odoo's renewal flow at all there is no residue, and on
     * one that uses it for a single contract in a hundred the rates are very nearly right and four
     * emptied cards would be the worse answer. So they are published with the disclosure the
     * detectors already carry, and withheld only where the residue is MATERIAL — a tenth of the
     * closed contracts or more. Before this decision they were published at every residue, up to
     * and including a month of nothing but unmatched renewals, where revenue churn reads 100%.
     *
     * ## The predicate, and why this one
     *
     * `renewed_unlinked` over `churned + renewed`: the contracts that left the billing book, one
     * way or the other. Note what the denominator is NOT. `renewed_unlinked` is incremented in the
     * churn branch of `bridge()`, beside `churned++` and never instead of it — an unmatched
     * renewal is a subset of the churn, not a fifth category beside it — so
     * `churned + renewed + renewed_unlinked` would count the residue twice and understate its
     * share by up to a tenth of itself. `churned + renewed` counts every closed contract exactly
     * once, which is the population whose composition decides whether a retention figure means
     * anything.
     *
     * Not `opening` either, which is the rates' own denominator: a book of a thousand contracts
     * that closed two, one of them an unmatched renewal, has a residue of a fifth of its closures
     * and a fiftieth of a per cent of its opening. The rates are about what left, so the test is
     * about what left.
     *
     * A denominator of nought withholds nothing. Nothing closed means no residue either — the
     * count is a subset of the churn — so the only rates null there are the ones whose own
     * denominator is nought, which they already were.
     *
     * @param  array<string, Money>  $totals
     * @param  array<string, array<string, true>>  $customers
     * @param  array<string, int>  $counts
     * @return array{rates: array<string, ?string>, rates_withheld: bool, rates_reason: ?string, rates_reason_ar: ?string}
     */
    private function rates(array $totals, array $customers, array $counts): array
    {
        $unlinked = $counts['renewed_unlinked'];
        $closed = $counts['churned'] + $counts['renewed'];

        // A tenth or more, in integers, so a residue of 1 in 10 withholds and 1 in 11 does not
        // without a rounding rule deciding it.
        if ($closed > 0 && $unlinked * 10 >= $closed) {
            return [
                'rates' => [
                    'gross_revenue_retention' => null,
                    'net_revenue_retention' => null,
                    'revenue_churn' => null,
                    'customer_churn' => null,
                ],
                'rates_withheld' => true,
                'rates_reason' => 'Too many renewals could not be matched to a successor for a '
                    .'retention figure to mean anything: '.$unlinked.' of the '.$closed
                    .' contracts that left the billing book '.($unlinked === 1 ? 'is' : 'are')
                    .' in Odoo\'s renewed stage with no successor this platform can see, so '
                    .($unlinked === 1 ? 'its' : 'their').' revenue is counted as churn. The four '
                    .'rates are withheld rather than published wrong. The bridge\'s own amounts '
                    .'above are unaffected and still reconcile.',
                'rates_reason_ar' => 'تعذّر مطابقة عدد من التجديدات بعقد لاحق يفوق ما يبقى معه '
                    .'لمعدّل الاحتفاظ معنى: '.Figures::inline((string) $unlinked).' من '
                    .Figures::inline((string) $closed).' عقداً غادرت دفتر الفوترة هي في مرحلة '
                    .'«مجدَّد» في أودو بلا عقد لاحق تراه هذه المنصة، فيُحتسب إيرادها انتهاءً. '
                    .'والمعدّلات الأربعة محجوبة بدل نشرها خاطئة. أما مبالغ الجسر أعلاه فغير '
                    .'متأثرة وما تزال متطابقة.',
            ];
        }

        return [
            'rates' => $this->retention($totals, $customers),
            'rates_withheld' => false,
            'rates_reason' => null,
            'rates_reason_ar' => null,
        ];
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
     * @return array<int, array{billing: bool, amount: string, currency: string, customer: ?string, company: int, plan: ?int, cycle: ?string, state: ?string, first_sighting: bool, key: string, parent_key: ?string}>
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
            // The order's own Odoo id and the id of the order it renews, so `bridge()` can pair a
            // predecessor moved to `5_renewed` with the successor now carrying its revenue. Both
            // come from beside the observations for the same reason `removed_on` does: a renewal
            // link is a fact about the order, not a measurement of it, and it does not change.
            ->selectRaw('so.odoo_id as order_odoo_id, so.subscription_parent_odoo_id')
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
                // The renewal chain, keyed the way an Odoo id has to be keyed: by account. Two
                // connected databases number their orders from 1, so the bare id names nothing.
                'key' => (int) $row->odoo_connection_id.CounterpartyKey::SEPARATOR.(int) $row->order_odoo_id,
                'parent_key' => $row->subscription_parent_odoo_id === null
                    ? null
                    : (int) $row->odoo_connection_id.CounterpartyKey::SEPARATOR.(int) $row->subscription_parent_odoo_id,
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
            'currency_decimals' => CurrencyPrecision::for($currency),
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
            /*
             * Not withheld — unavailable, which is a different thing and already said above.
             * `rates_withheld` names one cause (too many unmatched renewals) and claiming it for
             * a window nothing was observed in would misreport why the cards are empty; `reason`
             * and `basis` carry the real one.
             */
            'rates_withheld' => false,
            'rates_reason' => null,
            'rates_reason_ar' => null,
            'unconvertible' => [],
            'basis' => (string) $coverage['detail'],
            'basis_ar' => (string) $coverage['detail_ar'],
        ];
    }

    /**
     * @param  array<string, mixed>  $coverage
     * @return array<string, mixed>
     */
    private static function noSeries(array $coverage, string $currency, string $grain): array
    {
        return [
            'available' => false,
            'reason' => $coverage['reason'],
            'coverage' => $coverage,
            'currency' => $currency,
            'currency_decimals' => CurrencyPrecision::for($currency),
            'grain' => $grain,
            'points' => [],
            'unconvertible' => [],
            'basis' => (string) $coverage['detail'],
            'basis_ar' => (string) $coverage['detail_ar'],
        ];
    }

    /**
     * Why these contracts come to no one amount, where those that bill are kept in several Odoo accounts.
     *
     * @param  array<array-key, array<string, mixed>>  $observations
     */
    private static function apart(array $observations): ?Metric
    {
        return AccountsApart::among(array_column(array_filter($observations, static fn (array $one): bool => $one['billing']), 'company'));
    }

    /**
     * The coverage as it is, with why there is no amount beside it.
     *
     * @param  array<string, mixed>  $coverage
     * @return array<string, mixed>
     */
    private static function saying(array $coverage, Metric $why): array
    {
        return [...$coverage, 'reason' => $why->reason, 'detail' => $why->detail, 'detail_ar' => $why->detailAr];
    }
}
