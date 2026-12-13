<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * The change between one figure and another, with the cases that make percentages lie handled
 * explicitly rather than by rounding them away.
 *
 * - Both periods empty: no activity. Not "0% change", which implies something held steady.
 * - Nothing before, something now: new. A percentage against a base of zero is not a large
 *   number, it is an undefined one.
 * - A negative baseline: the absolute change is reported and the percentage withheld. Moving from
 *   a loss of 100 to a profit of 50 is not "150% growth" in any sense a reader would take from it.
 */
final class Delta implements JsonSerializable
{
    private function __construct(
        public readonly Metric $current,
        public readonly Metric $comparison,
        public readonly Metric $absolute,
        public readonly Metric $percent,
        public readonly string $direction,
        public readonly ?string $note = null,
    ) {}

    public static function between(Metric $current, Metric $comparison, bool $higherIsBetter = true): self
    {
        if (! $current->isAvailable() || ! $comparison->isAvailable()) {
            $reason = ! $current->isAvailable() ? (string) $current->reason : (string) $comparison->reason;

            return new self(
                $current,
                $comparison,
                Metric::unavailable($reason),
                Metric::unavailable($reason),
                'unknown',
            );
        }

        $now = self::decimal($current);
        $before = self::decimal($comparison);

        if ($now === null || $before === null) {
            return new self($current, $comparison, Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), 'unknown');
        }

        $difference = $now->minus($before);
        $absolute = self::like($current, $difference);

        if ($now->isZero() && $before->isZero()) {
            return new self($current, $comparison, $absolute, Metric::unavailable(Unavailable::NO_ACTIVITY), 'flat');
        }

        if ($before->isZero()) {
            return new self(
                $current,
                $comparison,
                $absolute,
                Metric::unavailable(Unavailable::NEW_ACTIVITY),
                $now->isNegative() ? 'down' : 'up',
            );
        }

        $direction = match (true) {
            $difference->isZero() => 'flat',
            $difference->isNegative() => 'down',
            default => 'up',
        };

        if ($before->isNegative()) {
            return new self(
                $current,
                $comparison,
                $absolute,
                Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, 'The earlier period is negative, so a percentage change would not mean what it appears to mean.'),
                $direction,
                'baseline_negative',
            );
        }

        $percent = $difference->multipliedBy(100)->dividedBy($before, 2, RoundingMode::HalfUp);

        return new self($current, $comparison, $absolute, Metric::ok($percent), $direction);
    }

    /** Whether the movement is good news, which the interface needs in order to pick a colour. */
    public function isFavourable(bool $higherIsBetter): bool
    {
        return match ($this->direction) {
            'up' => $higherIsBetter,
            'down' => ! $higherIsBetter,
            default => true,
        };
    }

    private static function decimal(Metric $metric): ?BigDecimal
    {
        $value = $metric->value;

        return match (true) {
            $value instanceof Money => $value->amount,
            $value instanceof BigDecimal => $value,
            is_int($value) => BigDecimal::of($value),
            default => null,
        };
    }

    /** The difference, carried in the same shape as the figures it came from. */
    private static function like(Metric $current, BigDecimal $value): Metric
    {
        $money = $current->money();

        if ($money !== null) {
            return Metric::ok(Money::of($value->toScale(CurrencyPrecision::for($money->currency) + 3, RoundingMode::HalfUp), $money->currency));
        }

        if (is_int($current->value)) {
            return Metric::ok((int) (string) $value->toScale(0, RoundingMode::HalfUp));
        }

        return Metric::ok($value);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $payload = [
            'current' => $this->current,
            'comparison' => $this->comparison,
            'absolute' => $this->absolute,
            'percent' => $this->percent,
            'direction' => $this->direction,
        ];

        if ($this->note !== null) {
            $payload['note'] = $this->note;
        }

        return $payload;
    }
}
