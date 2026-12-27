<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Money\Money;

/** Movements of one day the bank tells as pending, added up. Those that go out are below nought. */
final readonly class Waiting
{
    public function __construct(public Money $amount, public string $day) {}
}
