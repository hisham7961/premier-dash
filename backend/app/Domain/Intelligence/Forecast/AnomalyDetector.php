<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Finds the buckets a measured series does not explain.
 *
 * Built on the **median and the median absolute deviation**, not the mean and the standard
 * deviation. The reason is the whole point of the exercise: one enormous month drags a mean
 * up and inflates a standard deviation, so the very outlier being looked for raises the bar
 * until it no longer clears it. A median barely moves, and a MAD barely widens, so the
 * outlier stays an outlier. This is the Iglewicz–Hoaglin modified z-score, and 3.5 is its
 * conventional threshold.
 *
 * Where the series has a season, the baseline is the series with its season removed, so a
 * December that is always large is not reported as a surprise every December.
 *
 * What this deliberately is not: a cause, a ranking of importance, or an alert. It marks
 * buckets worth opening. Nothing here decides that an unusual month was *bad*, because a
 * month can be unusual for a reason the mirror cannot see.
 */
final class AnomalyDetector
{
    /** The modified z-score beyond which a bucket is reported. */
    public const THRESHOLD = '3.5';

    /** 0.6745 is the 0.75 quantile of the normal distribution, which makes MAD comparable to σ. */
    private const CONSISTENCY = '0.6745';

    /** The equivalent constant when the spread is measured as a mean rather than a median. */
    private const MEAN_CONSISTENCY = '0.7979';

    /** Below this there is no distribution to speak of, and anything would look unusual. */
    public const FLOOR = 8;

    /**
     * @param  string|null  $threshold  Override the default, for a reader who wants more or fewer.
     * @return list<Anomaly>
     */
    public function scan(Series $history, string $grain, ?string $threshold = null): array
    {
        if ($history->count() < self::FLOOR) {
            return [];
        }

        $values = $history->values();
        $buckets = $history->buckets();
        $season = ForecastMethod::seasonFor($grain);

        // Two full cycles before a season is trusted: one cycle is a shape seen once, which
        // is indistinguishable from a run of unusual months.
        $deseasonalised = ($season !== null && count($values) >= 2 * $season)
            ? $this->withoutSeason($values, $season)
            : $values;

        $median = $this->median($deseasonalised);
        $deviations = array_map(
            static fn (BigDecimal $value): BigDecimal => $value->minus($median)->abs(),
            $deseasonalised,
        );
        $spread = $this->median($deviations);
        $constant = self::CONSISTENCY;

        if ($spread->isZero()) {
            // More than half the buckets are identical, which makes the median deviation
            // zero and the score undefined. A series of twelve identical months with one
            // enormous one is exactly this shape, and reporting nothing would be the wrong
            // answer, so the spread is measured as a mean instead — the fallback Iglewicz and
            // Hoaglin give for the case, with its own consistency constant.
            $spread = ForecastMethod::mean($deviations);
            $constant = self::MEAN_CONSISTENCY;
        }

        if ($spread->isZero()) {
            // Every bucket identical: there is no scale to measure a surprise against, and
            // dividing by it would make the first flicker an infinite one.
            return [];
        }

        $limit = BigDecimal::of($threshold ?? self::THRESHOLD);
        $out = [];

        foreach ($deseasonalised as $index => $value) {
            $score = BigDecimal::of($constant)
                ->multipliedBy($value->minus($median))
                ->dividedBy($spread, ForecastMethod::SCALE, RoundingMode::HalfUp);

            if ($score->abs()->compareTo($limit) < 0) {
                continue;
            }

            // Reported against the measured figure and the baseline the reader can see, not
            // against the deseasonalised intermediate, which is an artefact of the method.
            $expected = $values[$index]->minus($value)->plus($median);

            $out[] = new Anomaly(
                bucket: $buckets[$index],
                direction: $score->isPositive() ? Anomaly::HIGH : Anomaly::LOW,
                observed: $values[$index],
                expected: $expected->toScale(4, RoundingMode::HalfUp),
                deviation: $values[$index]->minus($expected)->toScale(4, RoundingMode::HalfUp),
                score: $score->toScale(2, RoundingMode::HalfUp),
            );
        }

        return $out;
    }

    /**
     * @param  list<BigDecimal>  $values
     * @return list<BigDecimal>
     */
    private function withoutSeason(array $values, int $season): array
    {
        $out = [];

        for ($position = 0; $position < $season; $position++) {
            $atPosition = [];

            for ($index = $position; $index < count($values); $index += $season) {
                $atPosition[] = $values[$index];
            }

            $offset = $this->median($atPosition)->minus($this->median($values));

            for ($index = $position; $index < count($values); $index += $season) {
                $out[$index] = $values[$index]->minus($offset);
            }
        }

        ksort($out);

        return array_values($out);
    }

    /** @param list<BigDecimal> $values */
    private function median(array $values): BigDecimal
    {
        if ($values === []) {
            return BigDecimal::zero();
        }

        usort($values, static fn (BigDecimal $a, BigDecimal $b): int => $a->compareTo($b));
        $count = count($values);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return $values[$middle];
        }

        return $values[$middle - 1]
            ->plus($values[$middle])
            ->dividedBy(2, ForecastMethod::SCALE, RoundingMode::HalfUp);
    }
}
