<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * The seven facts about one attempt that a policy may be written about.
 *
 * A fact nobody has recorded is null or empty and is never a match. A policy written for one
 * activity does not speak about a business whose activity is not on record.
 */
final readonly class ResolutionContext
{
    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $jurisdictionLineage  nearest first
     * @param  list<string>  $activityCodes
     */
    public function __construct(
        public string $operation,
        public array $companyIds = [],
        public ?int $legalEntityId = null,
        public array $jurisdictionLineage = [],
        public array $activityCodes = [],
        public bool $hasFinding = false,
        public ?string $violationType = null,
        public ?string $severity = null,
        public ?int $ruleVersionId = null,
    ) {}

    /**
     * The same attempt, seen through one finding.
     *
     * The finding's own country and activities win where it names them, because a filing missed in
     * one country is not a finding about another.
     */
    public function about(Finding $finding): self
    {
        return new self(
            operation: $this->operation,
            companyIds: $this->companyIds,
            legalEntityId: $this->legalEntityId,
            jurisdictionLineage: $finding->jurisdictionLineage !== [] ? $finding->jurisdictionLineage : $this->jurisdictionLineage,
            activityCodes: $finding->activityCodes !== [] ? $finding->activityCodes : $this->activityCodes,
            hasFinding: true,
            violationType: $finding->violationType,
            severity: $finding->severity,
            ruleVersionId: $finding->ruleVersionId,
        );
    }
}
