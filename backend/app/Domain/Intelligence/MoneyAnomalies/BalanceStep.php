<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\MoneyAnomalies;

use App\Domain\Money\Money;

/** Two balances of an account one after the other, and what was moved between them as far as it was told. */
final readonly class BalanceStep
{
    public function __construct(public int $source, public string $from, public string $to, public Money $before, public Money $after, public Money $moved) {}
}
