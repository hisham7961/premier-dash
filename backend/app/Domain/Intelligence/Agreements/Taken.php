<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/** What was taken from some orders or payments and what was agreed for the same ones. */
final readonly class Taken
{
    /**
     * @param  BigDecimal  $on  what it was taken of
     * @param  list<array{charge: Charge, agreed: Money, more: Money}>  $apart  those that differ by more than rounding, the largest first; `more` below nought is that less was taken
     * @param  list<array{charge: Charge, why: string}>  $out
     */
    public function __construct(public Money $agreed, public Money $taken, public BigDecimal $on, public int $number, public array $apart, public array $out) {}

    /** What was taken above what was agreed, all together; null where nothing was. */
    public function more(): ?Money
    {
        $more = $this->taken->minus($this->agreed);

        return $this->apart !== [] && $more->isPositive() ? $more : null;
    }
}
