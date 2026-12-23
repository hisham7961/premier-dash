<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalTaxonomy;
use App\Models\User;

/**
 * Taking a described form, taxonomy or layout into use, once somebody has approved the whole of it.
 *
 * Somebody who neither asked for it nor wrote in it. The gate knows who asked, and only this knows
 * who wrote: a colleague who asks on the writer's behalf does not make the writer a second reader.
 */
final class AdoptionDecision implements DecisionRule
{
    public const ADOPTED = 'legal.filing_reference_approved';

    public const REFUSED = 'legal.filing_reference_refused';

    public function __construct(
        private readonly PublishedLibrary $library,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $row = self::subject($request);

        if ($row === null) {
            return ['unknown:subject'];
        }

        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if ($row->status !== $row::DRAFT || $request->subject_version !== $row->definitionDigest()) {
            return ['state_moved'];
        }

        return [...($row->wasWrittenBy($by) ? ['written_by_you'] : []), ...$this->library->problemsAdopting($row)];
    }

    public function decided(Approval $decided, User $by): void
    {
        $row = self::subject($decided);

        if ($row === null) {
            return;
        }

        if ($decided->isApproved()) {
            $row->forceFill(['status' => $row::APPROVED, 'approval_id' => $decided->id])->save();
        }

        $this->audit->log($decided->isApproved() ? self::ADOPTED : self::REFUSED, $row, [
            'approval_id' => (int) $decided->id, 'code' => $row->code, 'version' => $row->version,
        ], actor: $by);
    }

    private static function subject(Approval $request): LegalFormDefinition|LegalFormLayout|LegalTaxonomy|null
    {
        return match ($request->subject_type) {
            LegalFormDefinition::class => LegalFormDefinition::query()->find($request->subject_id),
            LegalTaxonomy::class => LegalTaxonomy::query()->find($request->subject_id),
            LegalFormLayout::class => LegalFormLayout::query()->find($request->subject_id),
            default => null,
        };
    }
}
