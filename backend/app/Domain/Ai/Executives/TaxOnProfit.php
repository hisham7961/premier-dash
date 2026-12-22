<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;
use App\Models\User;

/** What the approved rules charge on a profit, as the tax page states it to this reader. */
interface TaxOnProfit
{
    /** @return array{0: Metric, 1: list<int>} the tax, and the rule versions it was worked out under */
    public function charged(LegalEntity $entity, string $from, string $to, User $reader): array;
}
