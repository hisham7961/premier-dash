<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Evidence;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Models\ComplianceAssessment;
use App\Models\ComplianceControlException;
use App\Models\ComplianceControlTest;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Pointing at a stored document as the proof of something.
 *
 * The file itself stays in the document register, which holds its bytes, its hold and its retention.
 * This copies the version and the digest as they were when it was relied on, and it moves no
 * status: attaching a file to a requirement leaves it exactly as unassessed as it was.
 */
final readonly class EvidenceLinks
{
    /** @var array<class-string<Model>, string> What may be supported, and the column that says so. */
    private const SUBJECTS = [
        ComplianceRecord::class => 'compliance_record_id',
        ComplianceRequirement::class => 'compliance_requirement_id',
        ComplianceAssessment::class => 'compliance_assessment_id',
        ComplianceWorkflowRunStep::class => 'compliance_workflow_run_step_id',
        ComplianceControlTest::class => 'compliance_control_test_id',
        ComplianceControlException::class => 'compliance_control_exception_id',
        ComplianceNotice::class => 'compliance_notice_id',
    ];

    public function __construct(
        private LegalEntityContext $entities,
        private AuditLogger $audit,
    ) {}

    /** @return array{0: ComplianceEvidence|null, 1: list<string>} */
    public function link(Model $subject, int $documentId, ?string $note, User $by): array
    {
        $entityId = (int) $subject->getAttribute('legal_entity_id');

        if (! $this->entities->isGranted($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        $document = $this->documentOf($entityId, $documentId);

        return $document instanceof LegalDocument
            ? [$this->keep($subject, $document, $note, $by), []]
            : [null, ['unknown:legal_document']];
    }

    /**
     * Write down that a paper already found to be this entity's was relied on, with the version and
     * the fingerprint it has now. Once for one thing, however often it is said.
     */
    public function keep(Model $subject, LegalDocument $document, ?string $note, User $by): ComplianceEvidence
    {
        $column = self::columnFor($subject);
        $entityId = (int) $subject->getAttribute('legal_entity_id');

        $existing = ComplianceEvidence::query()
            ->where($column, $subject->getKey())
            ->where('legal_document_id', $document->id)
            ->first();

        if ($existing instanceof ComplianceEvidence) {
            return $existing;
        }

        $row = ComplianceEvidence::query()->create([
            'legal_entity_id' => $entityId,
            $column => $subject->getKey(),
            'legal_document_id' => $document->id,
            'document_version' => (int) $document->version,
            'document_sha256' => $document->loadMissing('attachment')->attachment?->sha256,
            'note' => $note === null || trim($note) === '' ? null : trim($note),
            'linked_by' => $by->id,
            'linked_at' => now(),
        ]);

        $this->audit->log('legal.evidence.linked', $row, [], [
            'legal_entity_id' => $entityId,
            'supports' => $column,
            'supports_id' => (int) $subject->getKey(),
            'legal_document_id' => (int) $document->id,
            'document_version' => (int) $document->version,
        ], $by);

        return $row;
    }

    /**
     * Take a document away from what it supported.
     *
     * Not from an assessment: what somebody relied on when they concluded is part of the
     * conclusion, and removing it afterwards would leave a judgement resting on nothing.
     *
     * @return list<string>
     */
    public function unlink(ComplianceEvidence $evidence, User $by): array
    {
        if (! $this->entities->isGranted((int) $evidence->legal_entity_id)) {
            return ['unknown:legal_entity'];
        }

        if ($evidence->compliance_assessment_id !== null) {
            return ['an_assessment_keeps_its_evidence'];
        }

        $context = [
            'legal_entity_id' => (int) $evidence->legal_entity_id,
            'legal_document_id' => (int) $evidence->legal_document_id,
            'document_version' => (int) $evidence->document_version,
        ];

        $evidence->delete();
        $this->audit->log('legal.evidence.unlinked', $evidence, [], $context, $by);

        return [];
    }

    /**
     * A current document of the same entity that whoever names it could open, or null. A replaced version is
     * not evidence of today.
     *
     * @param  ?int  $namedBefore  the paper the record names already
     */
    public function documentOf(int $entityId, int $documentId, ?int $namedBefore = null): ?LegalDocument
    {
        return LegalDocument::query()
            ->openToWhoeverAsks([$namedBefore])
            ->where('legal_entity_id', $entityId)
            ->where('state', LegalDocument::ACTIVE)
            ->with('attachment')
            ->find($documentId);
    }

    private static function columnFor(Model $subject): string
    {
        return self::SUBJECTS[$subject::class]
            ?? throw new LogicException($subject::class.' cannot carry compliance evidence.');
    }
}
