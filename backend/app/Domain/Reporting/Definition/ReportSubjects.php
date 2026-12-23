<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;

/**
 * Whom a report can be about, out of what is in scope for whoever asks for it.
 *
 * A report of the business is about companies from Odoo. One out of the legal record is about legal
 * entities, and some of those have no company at all. Whoever makes a file asks here, whether a person
 * pressed the button, a worker picked it up or a schedule came round, so that none of them counts
 * companies only.
 */
final readonly class ReportSubjects
{
    public function __construct(
        private CompanyContext $companies,
        private LegalEntityContext $entities,
        private LegalReports $legal,
    ) {}

    /** @return list<int> the legal entities it is about, and none for a report of the business */
    public function entities(string $report): array
    {
        return $this->isOfTheLegalRecord($report) ? $this->entities->ids() : [];
    }

    /** Whether there is anybody it could be about. Nothing in scope is nobody, and never everybody. */
    public function isAboutAnybody(string $report): bool
    {
        return ! $this->companies->isEmpty() || $this->entities($report) !== [];
    }

    public function isOfTheLegalRecord(string $report): bool
    {
        return $this->legal->answers($report);
    }
}
