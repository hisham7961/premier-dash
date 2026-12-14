<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;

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
 * business did not trade is absent, and `ForecastEngine` refuses a series with holes in it
 * rather than quietly treating the hole as no sales.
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
