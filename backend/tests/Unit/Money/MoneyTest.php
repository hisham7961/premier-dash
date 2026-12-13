<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Domain\Money\Money;
use App\Domain\Money\MixedCurrencyException;
use TypeError;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Money must not be a float, ever.
 *
 * Extends the application test case rather than plain PHPUnit: currency precision is read from
 * configuration, so the container has to be booted for KWD to know it has three decimals.
 *
 * These tests exist because the failure they guard against is silent. A float arithmetic error
 * does not throw: it produces a figure that is wrong in the last decimal, which survives review,
 * reconciles to nothing, and is only noticed when someone adds up a column by hand.
 */
final class MoneyTest extends TestCase
{
    #[Test]
    public function it_refuses_to_be_built_from_a_float(): void
    {
        // Money::of accepts BigDecimal|string|int. Under strict types a float is a TypeError
        // at the boundary, which is the point: there is no path by which a binary float
        // becomes an amount of money.
        $this->expectException(TypeError::class);

        /** @phpstan-ignore-next-line deliberately wrong type */
        Money::of(10.25, 'KWD');
    }

    #[Test]
    public function an_invalid_currency_code_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::of('100', 'KUWAIT');
    }

    #[Test]
    public function the_classic_floating_point_error_does_not_occur(): void
    {
        // 0.1 + 0.2 === 0.3 is false in binary floating point. It must be true here.
        $sum = Money::of('0.1', 'KWD')->plus(Money::of('0.2', 'KWD'));

        self::assertSame('0.300', $sum->toResponseString());
        self::assertSame(0, $sum->compareTo(Money::of('0.3', 'KWD')));
    }

    #[Test]
    public function a_thousand_additions_of_a_third_of_a_fils_stay_exact(): void
    {
        $total = Money::zero('KWD');

        for ($i = 0; $i < 1000; $i++) {
            $total = $total->plus(Money::of('0.001', 'KWD'));
        }

        self::assertSame('1.000', $total->toResponseString());
    }

    #[Test]
    public function adding_two_currencies_throws_rather_than_producing_a_number(): void
    {
        $this->expectException(MixedCurrencyException::class);

        Money::of('100', 'KWD')->plus(Money::of('100', 'AED'));
    }

    #[Test]
    public function kuwaiti_dinars_carry_three_decimals_and_other_currencies_two(): void
    {
        self::assertSame('1.235', Money::of('1.2345', 'KWD')->toResponseString());
        self::assertSame('1.23', Money::of('1.2345', 'USD')->toResponseString());
        self::assertSame('1.23', Money::of('1.2345', 'AED')->toResponseString());
    }

    #[Test]
    public function rounding_is_half_up_so_a_half_fils_rounds_away_from_zero(): void
    {
        self::assertSame('0.126', Money::of('0.1255', 'KWD')->toResponseString());
        self::assertSame('-0.126', Money::of('-0.1255', 'KWD')->toResponseString());
    }

    #[Test]
    public function full_precision_is_kept_internally_and_only_rounded_for_display(): void
    {
        // Three amounts that each round down on their own but together round up. If the figures
        // were rounded as they were added, this would come to 0.003 instead of 0.004.
        $total = Money::of('0.0014', 'KWD')
            ->plus(Money::of('0.0014', 'KWD'))
            ->plus(Money::of('0.0014', 'KWD'));

        self::assertSame('0.004', $total->toResponseString());
    }

    #[Test]
    public function subtraction_and_negation_hold_their_sign(): void
    {
        $result = Money::of('100.000', 'KWD')->minus(Money::of('250.500', 'KWD'));

        self::assertSame('-150.500', $result->toResponseString());
        self::assertTrue($result->isNegative());
        self::assertSame('150.500', $result->negated()->toResponseString());
    }

    #[Test]
    public function zero_is_zero_in_every_currency_but_still_will_not_mix(): void
    {
        self::assertSame('0.000', Money::zero('KWD')->toResponseString());
        self::assertSame('0.00', Money::zero('USD')->toResponseString());

        $this->expectException(MixedCurrencyException::class);
        Money::zero('KWD')->plus(Money::zero('USD'));
    }
}
