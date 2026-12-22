<?php

declare(strict_types=1);

namespace App\Domain\Money;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use JsonSerializable;
use Stringable;

/**
 * An amount in a specific currency, held as an exact decimal.
 *
 * There is no float anywhere in this class, and no constructor that accepts one. Every
 * financial value in the application is a Money or a BigDecimal, from the database row to
 * the JSON response.
 *
 * Money is immutable; every operation returns a new instance. Adding two different
 * currencies throws rather than silently producing a meaningless number.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    /** Working precision. Rounding to the currency's own scale happens only at the edge. */
    public const SCALE = 6;

    /** The first amount that does not fit `numeric(20, 6)`, which is what a recorded amount is kept in. */
    public const TOO_LARGE = '100000000000000';

    private function __construct(
        public BigDecimal $amount,
        public string $currency,
    ) {}

    public static function of(BigDecimal|string|int $amount, string $currency): self
    {
        $currency = strtoupper(trim($currency));

        if (strlen($currency) !== 3) {
            throw new \InvalidArgumentException("Invalid currency code: '{$currency}'");
        }

        $decimal = $amount instanceof BigDecimal
            ? $amount
            : BigDecimal::of((string) $amount);

        return new self($decimal->toScale(self::SCALE, RoundingMode::HalfUp), $currency);
    }

    public static function zero(string $currency): self
    {
        return self::of('0', $currency);
    }

    /**
     * Guarded conversion from a value that may have come from a loose source.
     * Rejects floats explicitly: a float that reached here is a bug, not a value to coerce.
     */
    public static function fromDatabase(mixed $value, string $currency): self
    {
        if (is_float($value)) {
            throw new \InvalidArgumentException(
                'Refusing to build Money from a float. Financial values must stay decimal '
                .'from the database to the response.'
            );
        }

        if ($value === null || $value === '') {
            return self::zero($currency);
        }

        try {
            return self::of((string) $value, $currency);
        } catch (MathException $e) {
            throw new \InvalidArgumentException("Not a decimal value: '{$value}'", 0, $e);
        }
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->plus($other->amount), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->minus($other->amount), $this->currency);
    }

    public function multipliedBy(BigDecimal|string|int $factor): self
    {
        $factor = $factor instanceof BigDecimal ? $factor : BigDecimal::of((string) $factor);

        return new self(
            $this->amount->multipliedBy($factor)->toScale(self::SCALE, RoundingMode::HalfUp),
            $this->currency,
        );
    }

    public function dividedBy(BigDecimal|string|int $divisor): self
    {
        $divisor = $divisor instanceof BigDecimal ? $divisor : BigDecimal::of((string) $divisor);

        if ($divisor->isZero()) {
            throw new \DivisionByZeroError('Refusing to divide a monetary amount by zero.');
        }

        return new self(
            $this->amount->dividedBy($divisor, self::SCALE, RoundingMode::HalfUp),
            $this->currency,
        );
    }

    public function negated(): self
    {
        return new self($this->amount->negated(), $this->currency);
    }

    public function abs(): self
    {
        return new self($this->amount->abs(), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    public function isPositive(): bool
    {
        return $this->amount->isPositive();
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount->compareTo($other->amount);
    }

    /**
     * Round to the currency's own precision. This is a presentation step and happens once,
     * at the edge — never between intermediate calculations.
     */
    public function rounded(?int $decimals = null): self
    {
        $decimals ??= CurrencyPrecision::for($this->currency);

        return new self(
            $this->amount->toScale($decimals, RoundingMode::HalfUp),
            $this->currency,
        );
    }

    public function toDecimalString(): string
    {
        return (string) $this->amount;
    }

    /**
     * The value as it should appear in an API response: a decimal STRING, so a JavaScript
     * or Dart client cannot silently lose precision by parsing it as a double.
     */
    public function toResponseString(): string
    {
        return (string) $this->rounded()->amount;
    }

    public function jsonSerialize(): array
    {
        return [
            'amount' => $this->toResponseString(),
            'currency' => $this->currency,
            'decimals' => CurrencyPrecision::for($this->currency),
        ];
    }

    public function __toString(): string
    {
        return $this->toResponseString().' '.$this->currency;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new MixedCurrencyException(
                "Refusing to combine {$this->currency} with {$other->currency}. "
                .'Convert to a single reporting currency first.'
            );
        }
    }
}
