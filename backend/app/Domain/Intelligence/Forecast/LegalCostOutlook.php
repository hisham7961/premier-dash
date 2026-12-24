<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Grain;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The legal cost forecast, on the one forecast engine this platform has — V4 §4 (R4.18), §24 (R24.25).
 *
 * ## Why a legal figure is computed in the Intelligence module
 *
 * Two rules meet here and only one arrangement satisfies both. §2 forbids a second forecasting
 * engine — `ForecastEngine` exists and must be reused — and `ARCHITECTURE.md` §2 gives
 * `Domain/Legal` no dependency on `Domain/Intelligence`. A legal-cost projection computed inside
 * the Legal module would have to either import the engine (breaking the boundary) or grow a second
 * one (breaking §2's more important rule).
 *
 * So the projection lives beside the engine it reuses and reads nothing from the Legal module: its
 * input is a plain array of monthly buckets, which the caller builds from `LegalCostLedger`. The
 * arrangement has a second benefit that turned out to matter more than the first. R4.18 requires
 * that the committed figure and the forecast *"are never a single number"*, and they are now
 * produced by two classes in two modules that cannot see each other — there is no object anywhere
 * in the tree that holds both and could add them.
 *
 * ## It does not touch `CashFlowEngine`, deliberately
 *
 * `CashFlowEngine` never calls `ForecastEngine`, so that a projection is never double-counted
 * against a recorded obligation. A legal cost forecast reaching the cash-flow statement would do
 * exactly that: a committed renewal fee is already an obligation the statement schedules, and a
 * projection fitted to past spend includes the shape of renewals like it. The two stay apart here
 * for the same reason they stay apart there.
 *
 * ## Insufficient history is a named state, never a zero
 *
 * `Projection::insufficient()` already carries "what it would need and what it has", and this maps
 * that onto `Metric::unavailable(INSUFFICIENT_HISTORY)` with the counts in the meta. §35: missing
 * is not zero, and a legal cost forecast of nought is the single most reassuring wrong number this
 * screen could print.
 */
final readonly class LegalCostOutlook
{
    /** What each method is called where a person reads it: in English, then in Arabic. */
    private const METHODS = [
        ForecastMethod::NAIVE => ['the last value repeated', 'تكرار آخر قيمة'],
        ForecastMethod::SEASONAL_NAIVE => ['the same period of the last cycle', 'الفترة نفسها من الدورة السابقة'],
        ForecastMethod::MOVING_AVERAGE => ['a moving average', 'المتوسط المتحرك'],
        ForecastMethod::LINEAR_TREND => ['a straight-line trend', 'الاتجاه الخطي'],
        ForecastMethod::SEASONAL_TREND => ['a trend with a season', 'الاتجاه مع الموسمية'],
        ForecastMethod::EXPONENTIAL_SMOOTHING => ['exponential smoothing', 'التنعيم الأسّي'],
        ForecastMethod::CROSTON => ['intermittent demand (Croston)', 'الطلب المتقطّع (كروستون)'],
        ForecastMethod::CROSTON_SBA => ['intermittent demand, corrected for bias', 'الطلب المتقطّع (مصحَّح الانحياز)'],
    ];

    public function __construct(private ForecastEngine $engine = new ForecastEngine) {}

    /**
     * Project the next `$horizonMonths` of legal spend from a monthly history.
     *
     * The value is the **total over the horizon**, not a per-month figure: R4.18 asks for "a Legal
     * Cost Forecast for the horizon in scope", and a reader comparing it against a budget is
     * comparing totals. The per-bucket points travel in the meta so a chart can draw them without
     * a second call.
     *
     * @param  array<string, string>  $monthlyHistory  Bucket (first of month, ISO) to decimal string.
     *                                                 A month with no recorded spend is ABSENT, not
     *                                                 present as nought — the engine reads a hole
     *                                                 differently from a measured zero.
     * @param  list<string>  $monthsWithoutARate  Buckets dropped because a rate was missing.
     */
    public function project(
        array $monthlyHistory,
        string $currency,
        int $horizonMonths = 3,
        array $monthsWithoutARate = [],
    ): Metric {
        if ($horizonMonths < 1) {
            throw new \InvalidArgumentException('A forecast horizon is at least one month.');
        }

        $projection = $this->engine->project(
            Series::of($monthlyHistory),
            Grain::MONTH,
            $horizonMonths,
            // Legal spend cannot be negative, so a declining history is floored at nought rather
            // than extrapolated through it. The engine reports which bucket the floor began at.
            nonNegative: true,
        );

        if (! $projection->available) {
            return Metric::unavailable(
                Unavailable::INSUFFICIENT_HISTORY,
                sprintf(
                    'Months in a row with a cost recorded: %d are needed, and the record ends with %d.',
                    $projection->needs,
                    $projection->has,
                ),
                [
                    'observations_needed' => $projection->needs,
                    'observations_available' => $projection->has,
                    'horizon_months' => $horizonMonths,
                    'months_without_a_rate' => $monthsWithoutARate,
                    'this_is_not_zero' => 'A forecast that cannot be made is not a forecast of '
                        .'nothing. Record legal spend for more months, or read the recorded '
                        .'incurred and committed figures instead.',
                ],
                sprintf(
                    'الأشهر المتتالية التي سُجِّلت فيها تكلفة: المطلوب %d، والمتوفر في نهاية السجل %d.',
                    $projection->needs,
                    $projection->has,
                ),
            );
        }

        $total = BigDecimal::zero();
        $points = [];

        foreach ($projection->points as $point) {
            $total = $total->plus($point['value']);

            $points[] = [
                'bucket' => $point['bucket'],
                // An average of uneven months does not end after six decimals.
                'value' => $point['value']->toScale(6, RoundingMode::HalfUp)->__toString(),
                'lower' => $point['lower']?->toScale(6, RoundingMode::HalfUp)->__toString(),
                'upper' => $point['upper']?->toScale(6, RoundingMode::HalfUp)->__toString(),
            ];
        }

        [$method, $methodAr] = self::METHODS[$projection->method] ?? [(string) $projection->method, (string) $projection->method];

        $basis = sprintf(
            'What the next months (%d) may cost, worked out from the months with a recorded cost (%d). Method: %s.',
            $horizonMonths,
            count($monthlyHistory),
            $method,
        );

        $basisAr = sprintf(
            'ما قد تكلّفه الأشهر القادمة (%d)، محسوباً من الأشهر التي سُجِّلت فيها تكلفة (%d). الطريقة: %s.',
            $horizonMonths,
            count($monthlyHistory),
            $methodAr,
        );

        if ($monthsWithoutARate !== []) {
            $named = static fn (string $locale): string => implode(
                $locale === 'ar' ? '، ' : ', ',
                array_map(static fn (string $month): string => PeriodName::month($month, $locale), $monthsWithoutARate),
            );

            $basis .= sprintf(
                ' Months left out of the fit because no exchange rate was available for them (%d): %s.',
                count($monthsWithoutARate), $named('en'),
            );
            $basisAr .= sprintf(
                ' والأشهر المستبعدة من الحساب لعدم توفّر سعر صرف لها (%d): %s.',
                count($monthsWithoutARate), $named('ar'),
            );
        }

        return Metric::estimated(
            Money::of($total, $currency),
            $basis,
            [
                'horizon_months' => $horizonMonths,
                'grain' => Grain::MONTH,
                'method' => $projection->method,
                'method_version' => $projection->methodVersion(),
                // Every method tried, with how wrong it was on months it had not seen or why it could
                // not be tried: a projection whose method nobody can inspect rests on nothing.
                'methods_considered' => $projection->jsonSerialize()['considered'],
                'accuracy' => $projection->accuracy,
                'interval_shown' => $projection->intervalShown,
                'buckets_fitted' => count($monthlyHistory),
                'months_without_a_rate' => $monthsWithoutARate,
                'points' => $points,
                'excluded_buckets' => $projection->excluded,
                'excluded_because' => $projection->excludedReason,
                'floored' => $projection->floored,
                'is_not_a_commitment' => 'A projection extends the shape of measured history. It is '
                    .'not money owed, and the committed figure beside it is.',
            ],
            $basisAr,
        );
    }
}
