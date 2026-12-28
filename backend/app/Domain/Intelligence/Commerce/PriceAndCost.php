<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Money\Money;

/** One price beside what a piece costs and what the store and the payment take of it. */
final readonly class PriceAndCost
{
    /**
     * @param  ?Money  $cost  of one piece, as it was charged in the orders of these days
     * @param  ?string  $fees  out of a hundred of what is sold
     * @param  ?FeesTaken  $taken  what these fees rest on. All that is worked out with them is as sure as it is
     * @param  ?Money  $breakEven  the price without tax at which nothing is left and nothing lost, for these costs. It says nothing of who would buy
     * @param  ?string  $margin  out of a hundred of the price without tax, after the cost of the goods and the fees
     */
    public function __construct(public PriceSeen $price, public ?Money $cost, public ?string $fees, public ?Money $breakEven, public ?string $margin, public int $pieces, public ?FeesTaken $taken = null) {}
}
