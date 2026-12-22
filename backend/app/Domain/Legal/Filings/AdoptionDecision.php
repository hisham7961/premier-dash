<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\LegalFormDefinition;
use App\Models\LegalTaxonomy;
use App\Models\User;

/**
 * Taking a described form or taxonomy into use, once somebody has approved the whole of it.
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

        return $row->status !== $row::DRAFT || $request->subject_version !== $row->definitionDigest()
            ? ['state_moved']
            : $this->library->problemsAdopting($row);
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

    private static function subject(Approval $request): LegalFormDefinition|LegalTaxonomy|null
    {
        return match ($request->subject_type) {
            LegalFormDefinition::class => LegalFormDefinition::query()->find($request->subject_id),
            LegalTaxonomy::class => LegalTaxonomy::query()->find($request->subject_id),
            default => null,
        };
    }
}
