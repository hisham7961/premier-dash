<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * What is true today: no approved rule about deductible costs can exist, because the rule register
 * has no kind for one. The check says so and lists nothing.
 */
final class NoDeductionRules implements DeductionRules
{
    public function inForce(int $companyId, string $on): array
    {
        return [];
    }
}
