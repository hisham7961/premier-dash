<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Money\Money;

/** An amount a person marked as not to be used. */
final readonly class Marked
{
    /** @param  bool  $isLeftOut  the bank already leaves it out of what it calls available */
    public function __construct(public Money $amount, public bool $isLeftOut = false) {}
}
