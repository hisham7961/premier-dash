<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * An amount and what is not certain about it: exactly this much, this much or more, or this much up
 * to another.
 *
 * "This much or more" is not an estimate. Everything behind it was read, and what may be missing can
 * only add to it. Why there may be more is said once, as a gap, the way a missing figure says it.
 */
final readonly class KnownAmount
{
    private function __construct(
        public Metric $amount,
        public bool $isExact,
        public ?Money $upTo = null,
        public ?string $because = null,
    ) {}

    public static function exactly(Metric $amount): self
    {
        return new self($amount, true);
    }

    /** @param  Money|null  $upTo  null where nobody can say how much more there may be */
    public static function orMore(Metric $amount, string $because, ?Money $upTo = null): self
    {
        return new self($amount, false, $upTo, $because);
    }

    public static function unknown(Metric $why, string $because): self
    {
        return new self($why, true, null, $because);
    }

    public function isKnown(): bool
    {
        return $this->amount->isAvailable();
    }

    /**
     * As a rule is told it: `up_to` is there only where the amount is not exact, and null in it says
     * that nobody knows how much more.
     *
     * @return array{value: string|null, unit: string, up_to?: string|null}
     */
    public function toEvidence(string $currency): array
    {
        return [
            'value' => $this->amount->decimal(),
            'unit' => 'currency:'.$currency,
            ...($this->isExact ? [] : ['up_to' => $this->upTo?->toResponseString()]),
        ];
    }
}
