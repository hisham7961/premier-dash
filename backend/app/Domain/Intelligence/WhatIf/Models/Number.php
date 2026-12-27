<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * A number of a scenario, exact, or not known. What is worked out from something that is not known is not known either,
 * and says which lever it lacks. Nothing is rounded before it is told.
 */
final readonly class Number
{
    private function __construct(public ?BigRational $value, public ?string $lacks) {}

    /** @param  ?string  $lacks  what is not known, where the value is null */
    public static function of(BigRational|BigDecimal|string|int|null $value, ?string $lacks = null): self
    {
        return $value === null ? new self(null, $lacks ?? 'unknown') : new self(BigRational::of($value), null);
    }

    public function isKnown(): bool
    {
        return $this->value !== null;
    }

    public function plus(self|string|int $other): self
    {
        return $this->with($other, static fn (BigRational $one, BigRational $two): BigRational => $one->plus($two));
    }

    public function minus(self|string|int $other): self
    {
        return $this->with($other, static fn (BigRational $one, BigRational $two): BigRational => $one->minus($two));
    }

    /** Nothing, however often, is nothing: that needs no knowledge of the other. */
    public function times(self|string|int $other): self
    {
        $by = is_object($other) ? $other : self::of($other);

        return $this->value?->isZero() === true || $by->value?->isZero() === true ? self::of(0) : $this->with($by, static fn (BigRational $one, BigRational $two): BigRational => $one->multipliedBy($two));
    }

    /** Of nought there is no share: a figure divided by it is not known and never endless. */
    public function over(self|string|int $other, string $lacks = 'nothing_to_divide_by'): self
    {
        $by = is_object($other) ? $other : self::of($other);

        return $by->value?->isZero() === true && $this->isKnown() ? self::of(null, $lacks) : $this->with($by, static fn (BigRational $one, BigRational $two): BigRational => $one->dividedBy($two));
    }

    /** 45 out of a hundred, as a part of one. */
    public function part(): self
    {
        return $this->over(100);
    }

    /** What is left of one after this part of a hundred. */
    public function rest(): self
    {
        return self::of(1)->minus($this->part());
    }

    public function atLeast(self|string|int $other): self
    {
        return $this->with($other, static fn (BigRational $one, BigRational $two): BigRational => $one->isLessThan($two) ? $two : $one);
    }

    public function atMost(self|string|int $other): self
    {
        return $this->with($other, static fn (BigRational $one, BigRational $two): BigRational => $one->isGreaterThan($two) ? $two : $one);
    }

    /** Whether both are known and this one is the larger. */
    public function isAbove(self|string|int $other): bool
    {
        $other = is_object($other) ? $other : self::of($other);

        return $this->value !== null && $other->value !== null && $this->value->isGreaterThan($other->value);
    }

    public function isBelow(self|string|int $other): bool
    {
        $other = is_object($other) ? $other : self::of($other);

        return $this->value !== null && $other->value !== null && $this->value->isLessThan($other->value);
    }

    /** The next whole one, for what only comes whole. */
    public function up(): self
    {
        return $this->value === null ? $this : self::of($this->value->toScale(0, RoundingMode::Ceiling));
    }

    /** As many digits as a course of many steps needs, and no more: each step would double them. */
    public function short(): self
    {
        return $this->value === null ? $this : self::of($this->value->toScale(12, RoundingMode::HalfUp));
    }

    public function told(int $decimals): ?string
    {
        return $this->value === null ? null : (string) $this->value->toScale($decimals, RoundingMode::HalfUp);
    }

    /** @param  iterable<self>  $these */
    public static function sum(iterable $these): self
    {
        $sum = self::of(0);

        foreach ($these as $one) {
            $sum = $sum->plus($one);
        }

        return $sum;
    }

    /** @param  callable(BigRational, BigRational): BigRational  $work */
    private function with(self|string|int $other, callable $work): self
    {
        $other = is_object($other) ? $other : self::of($other);

        return match (true) {
            $this->value === null => $this,
            $other->value === null => $other,
            default => self::of($work($this->value, $other->value)),
        };
    }
}
