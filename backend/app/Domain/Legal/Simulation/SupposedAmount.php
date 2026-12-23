<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * An amount a scenario works with: one figure, the two ends it lies between, or none and why.
 *
 * A cost researched as a range, and a tax that may or may not come back, are ranges all the way
 * down. Both ends are carried through every step, so a profit is as wide as what it rests on and
 * never looks surer than that. What has no figure keeps its own reason, and whatever is worked out
 * from it has none either.
 */
final readonly class SupposedAmount
{
    private function __construct(
        public ?BigDecimal $low,
        public ?BigDecimal $high,
        public ?string $currency,
        public ?Metric $why,
    ) {}

    public static function of(BigDecimal|string|int $amount, string $currency): self
    {
        $amount = BigDecimal::of($amount);

        return new self($amount, $amount, strtoupper($currency), null);
    }

    public static function between(BigDecimal $one, BigDecimal $other, string $currency): self
    {
        return $one->isGreaterThan($other)
            ? new self($other, $one, strtoupper($currency), null)
            : new self($one, $other, strtoupper($currency), null);
    }

    public static function unknown(Metric $why): self
    {
        return new self(null, null, null, $why);
    }

    /** A figure somebody else worked out, with its own reason where there is none. */
    public static function read(Metric $figure): self
    {
        if ($figure->isRange() && $figure->low instanceof Money && $figure->high instanceof Money) {
            return self::between($figure->low->amount, $figure->high->amount, $figure->low->currency);
        }

        $money = $figure->money();

        return $figure->isAvailable() && $money !== null ? self::of($money->amount, $money->currency) : self::unknown($figure);
    }

    /** @phpstan-assert-if-true !null $this->low */
    public function isKnown(): bool
    {
        return $this->low !== null && $this->high !== null;
    }

    /** Known to be nothing at all, which an unknown amount never is. */
    public function isNought(): bool
    {
        return $this->isKnown() && $this->low->isZero() && $this->high->isZero();
    }

    public function plus(self $more): self
    {
        if (! $this->isKnown() || ! $more->isKnown()) {
            return $this->isKnown() ? $more : $this;
        }

        if ($this->currency !== $more->currency) {
            throw new \LogicException('Amounts in '.$this->currency.' and '.$more->currency.' are not added without a stated rate.');
        }

        return new self($this->low->plus($more->low), $this->high->plus($more->high), $this->currency, null);
    }

    public function negated(): self
    {
        return $this->isKnown() ? new self($this->high->negated(), $this->low->negated(), $this->currency, null) : $this;
    }

    public function minus(self $less): self
    {
        return $this->plus($less->negated());
    }

    /**
     * The same with each end worked on by itself, for what is not a sum: a tax in bands.
     *
     * @param  callable(BigDecimal): self  $worked  one end, and what it comes to
     */
    public function eachEnd(callable $worked): self
    {
        if (! $this->isKnown()) {
            return $this;
        }

        $low = $worked($this->low);

        if ($this->low->isEqualTo($this->high) || ! $low->isKnown()) {
            return $low;
        }

        $high = $worked($this->high);

        return $high->isKnown() ? self::between($low->low, $high->high, (string) $low->currency) : $high;
    }

    /** @param  array<string, mixed>  $meta */
    public function metric(array $meta = []): Metric
    {
        return match (true) {
            ! $this->isKnown() => $this->why,
            $this->low->isEqualTo($this->high) => SimulatedBasis::estimated(Money::of($this->low, (string) $this->currency), $meta),
            default => SimulatedBasis::range(Money::of($this->low, (string) $this->currency), Money::of($this->high, (string) $this->currency), $meta),
        };
    }
}
