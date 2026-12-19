<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * How wrong a method was, measured on history it had not seen.
 *
 * Section 15 asks for *"historical backtesting"* and *"forecast error measurement"*, and the
 * reason both are mandatory is that a forecast with no stated error is a number with no way
 * of judging it. These three are reported together because each hides something the others
 * show:
 *
 * - **MAE** is in the figure's own unit: dinars wrong, on average.
 * - **MAPE** is comparable across metrics, but is undefined where the actual was zero and
 *   explodes where it was near zero, so `skipped` says how many buckets it could not score.
 * - **RMSE** punishes a single large miss far more than several small ones, which is what a
 *   prediction interval has to be built from.
 *
 * There is a fourth state, and it is not an error of zero: a method the history was too short
 * to hold anything out from was never scored at all. `unscoreable()` carries the sentence
 * saying so, because a candidate listed beside the winner with an empty error column reads as
 * a method that scored badly rather than one that could not be tested.
 *
 * And a fifth, which is the difference between measuring something and publishing it.
 * `provisional()` is a method measured over fewer held-out windows than an error figure may be
 * quoted from: nothing is published, the sentence says what was and was not done, and the
 * figure survives only in `selectionMae`, where the engine's own comparison can reach it.
 */
final class Accuracy implements JsonSerializable
{
    /**
     * How small an actual may be, as a share of the typical actual, and still be scored by MAPE.
     *
     * The docblock above promises that `skipped` discloses both of MAPE's failure modes, and
     * the guard used to cover only the first: an actual of exactly zero was skipped, and an
     * actual of 0.500 beside actuals near 5,000 was scored — at 113,000%. One near-dead bucket
     * then turned the one error measure that is comparable across metrics into a six-figure
     * percentage, while the field beside it reported that nothing had been skipped. The floor
     * is read against the median of the actuals, so it scales with the series rather than
     * being a figure in dinars that means nothing on a count.
     */
    public const PERCENTAGE_FLOOR = '0.01';

    private function __construct(
        public readonly ?BigDecimal $mae,
        public readonly ?BigDecimal $mape,
        public readonly ?BigDecimal $rmse,
        public readonly int $folds,
        public readonly int $scored,
        public readonly int $skipped,
        /** @var array{en: string, ar: string}|null Why there is nothing to report, when there is nothing. */
        public readonly ?array $reason = null,
        public readonly ?int $needs = null,
        /**
         * The error the engine compares methods on, which exists where none may be published.
         *
         * The same figure as `mae` wherever an MAE is published; the two part company only on a
         * provisional score. Deliberately not serialised — a client that could read it would
         * print it, and the whole point of withholding `mae` is that one held-out window is not
         * evidence of how wrong a method is.
         */
        public readonly ?BigDecimal $selectionMae = null,
        /**
         * What these three figures are errors *in*, where that is not a bucket.
         *
         * Null on an ordinary series, where each pair is one predicted bucket against the figure
         * it turned out to be and the unit needs no explaining. Set on a sparse one, where the
         * pairs are totals over a window of several buckets — and set because without it the
         * numbers are not comparable with anything. A mean absolute error of 3.69 against a
         * bucket is a different claim from 3.69 against a three-month total, and the two look
         * identical in a column.
         *
         * @var array{en: string, ar: string}|null
         */
        public readonly ?array $basis = null,
        /**
         * How many buckets each error spans, which is what `basis` says in words.
         *
         * One on an ordinary series. On a sparse one it is the width of the held-out window, and
         * anything that scales this error to a span of days needs the number rather than the
         * sentence: a safety stock derived from an error over three months and read as an error
         * over one would be short by a factor of the square root of three, which is a plausible
         * figure and a wrong one.
         */
        public readonly int $spanBuckets = 1,
    ) {}

    public static function none(): self
    {
        return new self(null, null, null, 0, 0, 0);
    }

    /**
     * Scored against nothing, and the sentence that says why.
     *
     * @param  int  $folds  How many held-out windows there were — usually 0 or 1.
     * @param  int|null  $needs  How many observations would have been enough.
     */
    public static function unscoreable(string $reason, string $reasonAr, int $folds = 0, ?int $needs = null): self
    {
        return new self(null, null, null, $folds, 0, 0, ['en' => $reason, 'ar' => $reasonAr], $needs);
    }

    /**
     * Measured, and over too few windows for the measurement to be published.
     *
     * Scored by exactly the arithmetic `of()` uses, on exactly the same pairs, and then every
     * published field is withheld: a reader is owed the sentence rather than three figures that
     * rest on one origin. What is kept is `selectionMae`, and keeping it is the point. The
     * method this one would otherwise be passed over for was measured on the same series and
     * was often far worse — on a monthly series whose every December is 500 and every other
     * month 100, declining to look at the single window available to `seasonal_naive` at thirty
     * observations hands the December to a moving average that projects 100.000 for it. Not
     * comparing is not neutral; it is choosing whichever method the rest of the table leaves
     * standing.
     *
     * @param  list<array{actual: BigDecimal, predicted: BigDecimal}>  $pairs
     * @param  int  $folds  How many held-out windows there were — at least one, and too few.
     * @param  int  $needs  How many observations publishing would have taken.
     */
    public static function provisional(
        array $pairs,
        int $folds,
        string $reason,
        string $reasonAr,
        int $needs,
        ?array $basis = null,
        int $spanBuckets = 1,
    ): self {
        return new self(
            mae: null,
            mape: null,
            rmse: null,
            folds: $folds,
            scored: 0,
            skipped: 0,
            reason: ['en' => $reason, 'ar' => $reasonAr],
            needs: $needs,
            selectionMae: self::of($pairs, $folds)->mae,
            basis: $basis,
            spanBuckets: $spanBuckets,
        );
    }

    /**
     * @param  list<array{actual: BigDecimal, predicted: BigDecimal}>  $pairs
     * @param  array{en: string, ar: string}|null  $basis  What the errors are errors in, where
     *                                                     each pair is not one bucket.
     * @param  int  $spanBuckets  How many buckets each pair spans; one unless `$basis` says otherwise.
     */
    public static function of(array $pairs, int $folds, ?array $basis = null, int $spanBuckets = 1): self
    {
        if ($pairs === []) {
            return self::none();
        }

        $floor = self::percentageFloor($pairs);

        $absolute = BigDecimal::zero();
        $squared = BigDecimal::zero();
        $percentage = BigDecimal::zero();
        $scored = 0;

        foreach ($pairs as $pair) {
            $error = $pair['predicted']->minus($pair['actual']);
            $absolute = $absolute->plus($error->abs());
            $squared = $squared->plus($error->multipliedBy($error));

            // Zero has no percentage, and near-zero has one that says more about the divisor
            // than about the forecast. Both are counted rather than quietly averaged in.
            if ($pair['actual']->abs()->compareTo($floor) > 0) {
                $percentage = $percentage->plus(
                    $error->abs()
                        ->dividedBy($pair['actual']->abs(), ForecastMethod::SCALE, RoundingMode::HalfUp)
                        ->multipliedBy(100),
                );
                $scored++;
            }
        }

        $count = count($pairs);
        $mae = $absolute->dividedBy($count, 4, RoundingMode::HalfUp);

        return new self(
            mae: $mae,
            mape: $scored === 0 ? null : $percentage->dividedBy($scored, 2, RoundingMode::HalfUp),
            rmse: $squared->dividedBy($count, ForecastMethod::SCALE, RoundingMode::HalfUp)
                ->sqrt(4, RoundingMode::HalfUp),
            folds: $folds,
            scored: $count,
            skipped: $count - $scored,
            selectionMae: $mae,
            basis: $basis,
            spanBuckets: $spanBuckets,
        );
    }

    /**
     * The smallest actual MAPE will divide by: a share of the typical actual.
     *
     * The median and not the mean, for the same reason the anomaly detector uses one — the
     * near-dead bucket this floor exists to catch would drag a mean towards itself and lower
     * the bar it is being measured against.
     *
     * But a median can itself be nought, and on exactly the series the floor exists for. A book
     * that has gone quiet — actuals `[0, 0, 0, 0, 0, 0.5, 5000, 5100]` — has a median of nought, so
     * the floor becomes nought, the guard switches off, and the 0.5 bucket is divided into:
     * measured MAPE 333,300.65% against a prediction of 5,000. The very data the floor is for is
     * what disarmed it.
     *
     * So the median is taken over the actuals that are not nought. A zero actual is skipped by the
     * percentage anyway — `buckets_without_percentage` counts it, and MAE and RMSE still score it —
     * so the non-zero actuals are exactly the population the percentage is computed over, and the
     * floor should be a share of their scale rather than of a scale half of which the percentage
     * never sees. Where every actual is nought there is no percentage to compute at all and the
     * floor is irrelevant.
     *
     * MAE and RMSE are untouched: they divide by nothing and need no floor.
     *
     * @param  list<array{actual: BigDecimal, predicted: BigDecimal}>  $pairs
     */
    private static function percentageFloor(array $pairs): BigDecimal
    {
        $actuals = array_values(array_filter(
            array_map(
                static fn (array $pair): BigDecimal => $pair['actual']->abs(),
                $pairs,
            ),
            static fn (BigDecimal $actual): bool => ! $actual->isZero(),
        ));

        if ($actuals === []) {
            return BigDecimal::zero();
        }

        usort($actuals, static fn (BigDecimal $a, BigDecimal $b): int => $a->compareTo($b));
        $middle = intdiv(count($actuals), 2);

        $median = count($actuals) % 2 === 1
            ? $actuals[$middle]
            : $actuals[$middle - 1]->plus($actuals[$middle])->dividedBy(2, ForecastMethod::SCALE, RoundingMode::HalfUp);

        return $median->multipliedBy(self::PERCENTAGE_FLOOR);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'mae' => $this->mae?->__toString(),
            'mape' => $this->mape?->__toString(),
            'rmse' => $this->rmse?->__toString(),
            'folds' => $this->folds,
            'buckets_scored' => $this->scored,
            // Named rather than silently dropped: a MAPE over 40 of 48 buckets is a different
            // claim from a MAPE over all 48, and the reader is owed the difference.
            'buckets_without_percentage' => $this->skipped,
            // Present only when there is no error to report, so a candidate that could not be
            // held out from reads as untested rather than as perfect or as unreported.
            'reason' => $this->reason['en'] ?? null,
            'reason_ar' => $this->reason['ar'] ?? null,
            'observations_needed' => $this->needs,
            // What the three figures above are errors in, when that is not one bucket.
            'basis' => $this->basis['en'] ?? null,
            'basis_ar' => $this->basis['ar'] ?? null,
        ];
    }
}
