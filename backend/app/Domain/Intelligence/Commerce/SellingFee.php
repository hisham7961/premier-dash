<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use InvalidArgumentException;

/**
 * One fee as a contract writes it: an amount for each sale, a part of the price, or steps that change with the price.
 *
 * Each provider has its own list of these. Whether the part is taken of the price with tax or without is said with each
 * fee, for contracts differ in it, and there is no usual answer.
 */
final readonly class SellingFee
{
    /** @param  non-empty-list<array{from: BigRational, percent: BigRational, amount: BigRational}>  $steps  the fee from this price on: so much of all of it, and so much beside */
    private function __construct(public string $name, public bool $isOfPriceWithTax, public array $steps) {}

    public static function fixed(string $name, BigDecimal|string|int $amount): self
    {
        return new self($name, true, [self::step('0', '0', $amount)]);
    }

    public static function percent(string $name, BigDecimal|string|int $percent, bool $ofPriceWithTax = true, BigDecimal|string|int $beside = 0): self
    {
        return new self($name, $ofPriceWithTax, [self::step('0', $percent, $beside)]);
    }

    /**
     * The part changes with the price. Where `eachPart`, a step counts for what lies above it and not for the whole price.
     *
     * @param  non-empty-list<array{from: string|int, percent: string|int, amount?: string|int}>  $steps  the first begins at nought
     */
    public static function stepped(string $name, array $steps, bool $eachPart = false, bool $ofPriceWithTax = true): self
    {
        $made = array_map(static fn (array $one): array => self::step($one['from'], $one['percent'], $one['amount'] ?? 0), $steps);

        foreach ($made as $at => $one) {
            $at === 0 ? $one['from']->isZero() || throw new InvalidArgumentException('The first step begins at nought.') : $one['from']->isGreaterThan($made[$at - 1]['from']) || throw new InvalidArgumentException('Each step begins above the one before.');

            if ($eachPart && $at > 0) {
                // What the steps below took of their own parts, less what this one would have taken of them.
                $made[$at]['amount'] = $one['amount']->plus($made[$at - 1]['amount'])->plus($made[$at - 1]['percent']->minus($one['percent'])->multipliedBy($one['from']));
            }
        }

        return new self($name, $ofPriceWithTax, $made);
    }

    /** @return array{from: BigRational, percent: BigRational, amount: BigRational} the part out of one, not of a hundred */
    private static function step(BigDecimal|string|int $from, BigDecimal|string|int $percent, BigDecimal|string|int $amount): array
    {
        $made = ['from' => BigRational::of($from), 'percent' => BigRational::of($percent)->dividedBy(100), 'amount' => BigRational::of($amount)];

        array_any($made, static fn (BigRational $one): bool => $one->isNegative()) && throw new InvalidArgumentException('A fee takes away and never gives.');

        return $made;
    }
}
