<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;

/**
 * What is still owed on one tax of one place for one period, from whoever works it out.
 *
 * Asked before a liability is taken off, so that no more is taken off than is there.
 */
interface OutstandingTax
{
    public function left(LegalEntity $entity, int $companyId, int $jurisdictionId, string $tax, string $from, string $to): Metric;
}
