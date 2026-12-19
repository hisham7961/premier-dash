<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Models\AiSpend;

/**
 * A hold taken against the budget before a request goes out.
 *
 * It has to be settled or released. A reservation left behind holds money nobody spent and
 * eventually refuses calls the owner could afford, which is why `BudgetKeeper` sweeps stale
 * ones rather than trusting every path to finish tidily — a timeout is exactly the case where
 * a path does not.
 */
final class Reservation
{
    public function __construct(
        public readonly AiSpend $row,
        public readonly string $estimate,
    ) {}

    public function id(): int
    {
        return (int) $this->row->id;
    }
}
