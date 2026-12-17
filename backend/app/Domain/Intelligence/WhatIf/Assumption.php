<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf;

use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * One thing somebody supposed, and the factor it multiplies.
 *
 * Every assumption is a percentage change against a measured figure, and the whole of the sign
 * convention lives in {@see factor()} so that no caller has to remember which way a lever points. A
 * discount is the only one that runs backwards: giving away more of the price leaves less revenue,
 * so +10 per cent of discount is revenue multiplied by 0.9.
 *
 * The value is kept as a decimal string and turned into a factor with exact arithmetic. A
 * simulation that rounded its own inputs to a float would give two owners different answers to the
 * same question, and §36 asks for *deterministic calculation services*.
 */
final class Assumption implements JsonSerializable
{
    private function __construct(
        public readonly string $lever,
        /** The change in per cent, as an exact decimal string: "10", "-2.5", "0". */
        public readonly string $changePercent,
    ) {}

    /**
     * A percentage that will multiply money, so it does not arrive as a float.
     *
     * JSON hands a request a float whether anybody wanted one or not. The conversion to an exact
     * decimal therefore happens at the HTTP boundary, where the validator has already bounded the
     * value to four decimal places and three digits, which is a range PHP prints exactly. Below
     * that boundary there is no float in the arithmetic at all.
     */
    public static function of(string $lever, string|int $changePercent): self
    {
        return new self($lever, (string) BigDecimal::of((string) $changePercent));
    }

    /**
     * What this assumption multiplies the figure it touches by.
     *
     * A hundred per cent is one. A rise is more than one everywhere but the discount, where giving
     * away a greater share of the price is less money kept.
     */
    public function factor(): BigDecimal
    {
        $change = BigDecimal::of($this->changePercent)->dividedBy('100', 8);

        return $this->lever === Lever::DISCOUNT
            ? BigDecimal::one()->minus($change)
            : BigDecimal::one()->plus($change);
    }

    /** The same assumption at a different size, for a sensitivity row. */
    public function at(BigDecimal|string $changePercent): self
    {
        return new self($this->lever, (string) BigDecimal::of((string) $changePercent));
    }

    public function isZero(): bool
    {
        return BigDecimal::of($this->changePercent)->isZero();
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $spec = Lever::catalogue()[$this->lever];

        return [
            'lever' => $this->lever,
            'label' => $spec['en'],
            'label_ar' => $spec['ar'],
            'group' => $spec['group'],
            'touches' => $spec['touches'],
            'change_percent' => $this->changePercent,
            'factor' => (string) $this->factor(),
        ];
    }
}
