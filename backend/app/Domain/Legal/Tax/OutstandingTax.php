<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What is still owed on one tax of one place for one period, from whoever works it out.
 *
 * Asked before a liability is taken off, so that no more is taken off than is there. It is told to whoever
 * takes it off, so it is withheld from somebody who may not see it: "more than is owed" said of one amount
 * after another is the amount.
 */
interface OutstandingTax
{
    public function left(LegalEntity $entity, int $companyId, int $jurisdictionId, string $tax, string $from, string $to, User $reader): Metric;
}
