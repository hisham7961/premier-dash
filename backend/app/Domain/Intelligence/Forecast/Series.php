<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * An ordered run of measured buckets: the only thing a forecast is ever allowed to read.
 *
 * Deliberately decimal from end to end. A projection is an estimate rather than a recorded
 * amount, but it is an estimate *of money*, and a reader who sees 12,240.98 beside a recorded
 * 12,240.981 cannot tell whether the difference is the forecast or the arithmetic. Every
 * method below is rational — means, differences, a least-squares slope — so there is no
 * reason to leave decimal, and one reason not to.
 *
 * A gap is not a zero. The caller fills the buckets the engine actually returned; a month the
 * business did not trade is absent, and `ForecastEngine` never quietly treats the hole as no
 * sales. `gaps()` is what tells it there is one, and it is on this class rather than on the
 * engine because contiguity is a property of the series: every method in this namespace reads a
 * bucket by its position in the array, so a hole does not shorten the history, it shortens the
 * distance between the buckets either side of it. `contiguousTail()` is the run the engine
 * moves its fit onto, because one unmeasurable bucket is a reason to move off it rather than to
 * answer nothing at all — but only where the shorter run can still fit and test what the whole
 * history could. Where it cannot, the engine refuses and names the hole; `ForecastEngine` is
 * where that line is drawn and `docs/v2/FORECASTING.md` section 9 says why it is drawn there.
 */
final class Series
{
    /** @param list<array{bucket: string, value: BigDecimal}> $points */
    private function __construct(public readonly array $points) {}

    /** @param array<string, BigDecimal|int|string> $byBucket Bucket (ISO date) to value. */
    public static function of(array $byBucket): self
    {
        ksort($byBucket);

        $points = [];

        foreach ($byBucket as $bucket => $value) {
            $points[] = ['bucket' => (string) $bucket, 'value' => BigDecimal::of($value)];
        }

        return new self($points);
    }

    public function count(): int
    {
        return count($this->points);
    }

    /** @return list<BigDecimal> */
    public function values(): array
    {
        return array_map(static fn (array $point): BigDecimal => $point['value'], $this->points);
    }

    /** @return list<string> */
    public function buckets(): array
    {
        return array_map(static fn (array $point): string => $point['bucket'], $this->points);
    }

    /** The first $count points, which is what a backtest fits on. */
    public function first(int $count): self
    {
        return new self(array_slice($this->points, 0, max(0, $count)));
    }

    /** The last $count points, which is what a backtest scores against. */
    public function last(int $count): self
    {
        if ($count <= 0) {
            return new self([]);
        }

        return new self(array_slice($this->points, -$count));
    }

    public function isEmpty(): bool
    {
        return $this->points === [];
    }

    /**
     * The buckets this series is missing, for a run of consecutive periods at this grain.
     *
     * Empty when the series is contiguous, which is what every method in this namespace
     * assumes: the trend regresses on a bucket's position in the array and the seasonal
     * offsets index by it, so a missing bucket is read as its neighbours being adjacent.
     *
     * A bucket that cannot be read as a date returns no gaps rather than a false one. The
     * series would then be unusable for a different reason, and inventing a gap for it would
     * report the wrong thing.
     *
     * @return list<string> The absent buckets, written as the series writes its own.
     */
    public function gaps(string $grain): array
    {
        if (count($this->points) < 2) {
            return [];
        }

        $buckets = $this->buckets();
        $format = str_contains($buckets[0], ':') ? 'Y-m-d H:i:s' : 'Y-m-d';
        $out = [];

        try {
            $expected = CarbonImmutable::parse($buckets[0]);

            foreach (array_slice($buckets, 1) as $bucket) {
                $expected = self::step($expected, $grain, 1);
                $actual = CarbonImmutable::parse($bucket);

                while ($expected->lessThan($actual)) {
                    $out[] = $expected->format($format);
                    $expected = self::step($expected, $grain, 1);
                }

                // A bucket earlier than the one expected means the grain does not describe
                // this series at all — two readings inside one period, say. That is not a gap
                // and it is not this method's to report.
                if (! $expected->equalTo($actual)) {
                    return [];
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * The run of consecutive buckets that ends this series, and nothing before it.
     *
     * The tail and not the longest run anywhere, because a projection extends the end of a
     * history: fitted on an earlier run it would date its own first bucket inside measured
     * history, and the chart would draw a projection over months that were recorded. On a
     * series of January to March, May and June, the longer run is the first three and the
     * answer here is May and June.
     *
     * A contiguous series is its own tail, so this is a no-op on the ordinary case. A bucket
     * that cannot be read as a date stops the walk and leaves the series whole, for the reason
     * `gaps()` gives up on one: the series is then unusable for a different reason, and
     * trimming it would report the wrong one.
     */
    public function contiguousTail(string $grain): self
    {
        $count = count($this->points);

        if ($count < 2) {
            return $this;
        }

        $kept = 1;

        try {
            for ($index = $count - 1; $index > 0; $index--) {
                $earlier = CarbonImmutable::parse($this->points[$index - 1]['bucket']);
                $here = CarbonImmutable::parse($this->points[$index]['bucket']);

                if (! self::step($earlier, $grain, 1)->equalTo($here)) {
                    break;
                }

                $kept++;
            }
        } catch (\Throwable) {
            return $this;
        }

        return $this->last($kept);
    }

    /**
     * One bucket boundary moved $steps periods of $grain forward.
     *
     * Kept here, beside the gap check that reads backwards over a series, so the engine that
     * writes future buckets and the check that walks measured ones cannot disagree about what
     * "the next month" is. `addMonthsNoOverflow` because 31 January plus a month is February,
     * not 3 March.
     */
    public static function step(CarbonImmutable $from, string $grain, int $steps): CarbonImmutable
    {
        return match ($grain) {
            Grain::HOUR => $from->addHours($steps),
            Grain::DAY => $from->addDays($steps),
            Grain::WEEK => $from->addWeeks($steps),
            Grain::MONTH => $from->addMonthsNoOverflow($steps),
            Grain::QUARTER => $from->addMonthsNoOverflow(3 * $steps),
            default => $from->addYears($steps),
        };
    }

    /** How many buckets recorded any demand at all. */
    public function demandEvents(): int
    {
        return count(array_filter($this->values(), static fn (BigDecimal $value): bool => ! $value->isZero()));
    }

    /** True when any bucket is below nought, which the intermittent methods cannot read. */
    public function hasNegative(): bool
    {
        foreach ($this->values() as $value) {
            if ($value->isNegative()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this series is sparse enough for the intermittent methods to be worth offering.
     *
     * A long tail is the normal state of a medical or wholesale catalogue: a product sold eight
     * times in sixty days is not a noisy continuous series, it is a different shape, and the
     * continuous methods read it badly — a last value repeated projects nought whenever the
     * series happens to end on a quiet bucket, and a least-squares line through mostly-zeros
     * fits the quiet rather than the demand.
     *
     * The gate is **at least one bucket in four recording nothing**. Below that the series is
     * dense enough that the continuous methods read it correctly, and Croston degenerates: with
     * every interval equal to one it is exponential smoothing of the sizes under another name,
     * so offering it adds a candidate that cannot be better and can win the comparison on noise.
     *
     * A series with a negative bucket is refused outright rather than gated. Croston decomposes
     * a series into demand sizes and the intervals between them, and a negative is neither — a
     * month whose returns outran its sales is not a smaller order, and dividing a smoothed
     * mixture of the two by an interval produces a rate of nothing in particular.
     */
    public function isIntermittent(): bool
    {
        $count = $this->count();

        if ($count === 0 || $this->hasNegative()) {
            return false;
        }

        return $this->demandEvents() * 4 <= $count * 3;
    }

    /**
     * How many buckets pass, on average, between one demand and the next.
     *
     * Counted rather than smoothed: it is the length of the series divided by the number of
     * buckets that recorded anything, rounded up. The smoothed interval Croston carries is a
     * better estimate of the *next* interval and a worse description of the series as a whole,
     * and what this number is used for is deciding how wide a window has to be before it can be
     * expected to contain a demand at all.
     *
     * One on a dense series, which is the answer that makes the backtest leave it alone.
     */
    public function averageDemandInterval(): int
    {
        $events = $this->demandEvents();

        return $events === 0 ? 0 : (int) ceil($this->count() / $events);
    }

    /** True when every value is the same, which several methods cannot be scored on. */
    public function isFlat(): bool
    {
        $values = $this->values();

        if (count($values) < 2) {
            return true;
        }

        $first = $values[0];

        foreach ($values as $value) {
            if ($value->compareTo($first) !== 0) {
                return false;
            }
        }

        return true;
    }
}
