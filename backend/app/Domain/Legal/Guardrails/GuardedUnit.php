<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\LegalGuardrailPolicy;

/**
 * One legal person an attempt touches, with the companies of theirs it touches. Or a company that
 * has been matched to no legal person yet, on its own.
 *
 * A decision is made and recorded per unit, because two companies in one file are two answers, and
 * the record of one is not the other's to read.
 */
final readonly class GuardedUnit
{
    /** @param  list<int>  $companyIds */
    public function __construct(
        public ?int $legalEntityId,
        public array $companyIds,
    ) {}

    public function scopeKind(): string
    {
        return $this->legalEntityId === null
            ? LegalGuardrailPolicy::SCOPE_COMPANY
            : LegalGuardrailPolicy::SCOPE_LEGAL_ENTITY;
    }

    /** The company a decision is filed under. Only for a unit that has no legal person. */
    public function companyId(): ?int
    {
        return $this->legalEntityId === null ? ($this->companyIds[0] ?? null) : null;
    }

    /** The company whose audit trail carries this, or null for a legal person with none. */
    public function auditCompanyId(): ?int
    {
        return $this->companyIds === [] ? null : min($this->companyIds);
    }
}
