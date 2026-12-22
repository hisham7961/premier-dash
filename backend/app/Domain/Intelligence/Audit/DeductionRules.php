<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * The approved rules on deductible costs that covered a company over a period.
 *
 * A port, because the rules live in the legal module and the ledger is read here, and neither may
 * import the other.
 */
interface DeductionRules
{
    public function during(int $companyId, string $from, string $to): DeductionLaw;
}
