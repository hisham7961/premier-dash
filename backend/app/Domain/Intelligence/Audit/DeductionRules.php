<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * The approved rules on deductible costs that governed a company on a day.
 *
 * A port, because the rules live in the legal module and the ledger is read here, and neither may
 * import the other.
 */
interface DeductionRules
{
    /** @return list<DeductionRule> empty where nobody has approved one */
    public function inForce(int $companyId, string $on): array;
}
