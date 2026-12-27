<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Money\Money;

/** One bill of the way: what it is for, how much, and what is known of it beside that. */
final readonly class WayCost
{
    /**
     * @param  ?Money  $amount  null where it could not be turned into the currency of the answer
     * @param  ?bool  $comesBack  a tax that is given back; null is that nobody said
     * @param  ?bool  $isInStock  the books hold it in the value of the stock already; null is that nobody said
     * @param  ?string  $driver  one of `BroughtIn::BY_…`
     * @param  array<string, string>  $shares  approved for this kind of cost, by the key of the line
     */
    public function __construct(
        public string $key, public string $kind, public string $en, public string $ar, public ?Money $amount,
        public ?bool $comesBack = null, public ?bool $isInStock = null, public ?string $driver = null, public array $shares = [],
    ) {}
}
