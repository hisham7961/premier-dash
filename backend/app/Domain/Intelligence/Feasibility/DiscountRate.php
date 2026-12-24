<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * What money costs in a year, in per cent, and who says so.
 *
 * There is no usual rate: a present value at a rate nobody chose is a figure nobody asked for.
 */
final class DiscountRate implements JsonSerializable
{
    private function __construct(
        /** Per cent a year, as an exact decimal string. */
        public readonly string $percent,
        public readonly string $source,
        /** The day it was stated, where one was given. */
        public readonly ?string $on = null,
    ) {}

    public static function of(string|int $percent, string $source, ?string $on = null): self
    {
        $rate = PlanLine::number($percent, 'discount_rate.percent');

        if ($rate->isNegative() || $rate->isGreaterThan(1000)) {
            throw new InvalidProjectPlan(
                'discount_rate.percent',
                'A rate to discount with lies between 0 and 1000 per cent a year.',
                'معدل الخصم يكون بين 0 و1000 بالمئة في السنة.',
            );
        }

        if (trim($source) === '') {
            throw new InvalidProjectPlan(
                'discount_rate.source',
                'Say where the rate to discount with comes from.',
                'اذكر مصدر معدل الخصم.',
            );
        }

        return new self((string) $rate, trim($source), $on);
    }

    /** What one unit of money grows to in a year. */
    public function yearly(): BigDecimal
    {
        return BigDecimal::one()->plus(BigDecimal::of($this->percent)->dividedByExact(100));
    }

    /** @return array{percent: string, source: string, on: ?string} */
    public function jsonSerialize(): array
    {
        return ['percent' => $this->percent, 'source' => $this->source, 'on' => $this->on];
    }
}
