<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\EntityBooks;
use App\Models\ExpansionStudy;
use App\Models\LegalEntity;

/**
 * Whose exchange rates a study's costs are compared with.
 *
 * A place is not a company and has no rates of its own. The company the study is about lends its
 * own where it has books; a company nobody has formed has none, so the one its reader is looking at
 * does, and the comparison says whose they were.
 */
final class StudyRates
{
    public function __construct(private readonly CompanyContext $companies) {}

    public function companyFor(ExpansionStudy $study): ?int
    {
        $entity = $study->legalEntity;
        $own = $entity instanceof LegalEntity
            ? array_values(array_intersect(EntityBooks::verifiedCompanies($entity), $this->companies->grantedIds()))
            : [];

        return EntityBooks::ratesOf($own === [] ? $this->companies->ids() : $own, (string) $study->reporting_currency);
    }
}
