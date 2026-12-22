<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Evidence\EvidenceDisclosure;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Models\ComplianceAssessment;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceRequirement;
use App\Models\User;

/**
 * What one reader may see of a requirement, and the only place one becomes an answer.
 *
 * `source` holds what this class of source can say for itself and nothing another could: a law has
 * its rule version and its citations, a platform's rule its document and the day it was read. A
 * client that prints `source` can therefore never dress one up as another.
 */
final readonly class RequirementDisclosure
{
    public const WITH = [
        'legalEntity', 'subject', 'jurisdiction', 'owner:id,name', 'rule', 'ruleVersion.citations.sourceVersion.source',
        'agreement.attachment', 'policy', 'currentAssessment.evidence.document.attachment', 'controls.tests',
    ];

    public function __construct(
        public bool $people,
        private EvidenceDisclosure $evidence,
    ) {}

    public static function visibleTo(User $user): self
    {
        return new self(
            people: $user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            evidence: EvidenceDisclosure::visibleTo($user),
        );
    }

    /** @return array<string, mixed> */
    public function line(ComplianceRequirement $row): array
    {
        $status = Words::statusLabels()[$row->status];
        $source = Words::sourceLabels()[$row->source_class];
        $applies = Words::applicabilityLabels()[$row->applicability];
        $why = Words::reason($row->status_reason);
        $because = Words::reason($row->applicability_reason);
        $gaps = $row->applicability_gaps === [] || $row->applicability_gaps === null ? null : InputWords::missing(
            is_array($row->ruleVersion?->inputs) ? $row->ruleVersion->inputs : [],
            array_values(array_map(static fn (array $gap): string => (string) $gap['input'], $row->applicability_gaps)),
        );

        return [
            'id' => (int) $row->id,
            'module' => $row->module_key,
            'module_label' => ComplianceModuleRegistry::get((string) $row->module_key)?->label,
            'module_label_ar' => ComplianceModuleRegistry::get((string) $row->module_key)?->labelAr,
            'title' => $row->title,
            'title_ar' => $row->title_ar ?? $row->title,
            'source_class' => $row->source_class,
            'source_label' => $source['en'],
            'source_label_ar' => $source['ar'],
            'binding' => (bool) $row->is_binding,
            'origin' => $row->origin,
            'about' => $row->subject === null ? null : [
                'id' => (int) $row->subject->id,
                'kind' => $row->subject->kind,
                'label' => $row->subject->label,
                'label_ar' => $row->subject->label_ar ?? $row->subject->label,
            ],
            'jurisdiction' => RecordDisclosure::place($row->jurisdiction),
            'activity_codes' => $row->activity_codes ?? [],
            'applicability' => $row->applicability,
            'applicability_label' => $applies['en'],
            'applicability_label_ar' => $applies['ar'],
            'applicability_reason' => $because['en'] ?? null,
            'applicability_reason_ar' => $because['ar'] ?? null,
            'missing_facts' => $gaps['en'] ?? null,
            'missing_facts_ar' => $gaps['ar'] ?? null,
            'status' => $row->status,
            'status_label' => $status['en'],
            'status_label_ar' => $status['ar'],
            'status_reason' => $why['en'] ?? null,
            'status_reason_ar' => $why['ar'] ?? null,
            'owner' => $row->owner === null ? null : ['id' => (int) $row->owner->id, 'name' => $row->owner->name],
            'due_on' => $row->due_on?->toDateString(),
            'due_is_set_by_law' => $row->due_rule_version_id !== null,
            'last_reviewed_on' => $row->last_reviewed_on?->toDateString(),
            'next_review_on' => $row->next_review_on?->toDateString(),
            'source' => $this->source($row),
            'controls' => ControlPosition::of($row)->toArray(),
            'retired_at' => $row->retired_at?->toIso8601String(),
            'retired_because' => Words::reason($row->retired_because)['en'] ?? null,
            'retired_because_ar' => Words::reason($row->retired_because)['ar'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    public function full(ComplianceRequirement $row): array
    {
        $row->loadMissing(['assessments.evidence.document.attachment', 'evidence.document.attachment']);

        return [
            ...$this->line($row),
            'detail' => $row->detail,
            'detail_ar' => $row->detail_ar ?? $row->detail,
            'assessments' => $row->assessments
                ->sortByDesc(static fn (ComplianceAssessment $one): string => $one->assessed_on->toDateString().'#'.str_pad((string) $one->id, 20, '0', STR_PAD_LEFT))
                ->map(fn (ComplianceAssessment $one): array => $this->assessment($one, (int) $row->current_assessment_id))
                ->values()->all(),
            'evidence' => $row->evidence->map(fn (ComplianceEvidence $one): array => $this->evidence->line($one))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function source(ComplianceRequirement $row): array
    {
        return match ($row->source_class) {
            Words::STATUTE => [
                'rule_version_id' => (int) $row->legal_rule_version_id,
                'rule_version' => $row->ruleVersion?->version_label,
                'effective_from' => $row->ruleVersion?->effective_from?->toDateString(),
                'obligation_id' => $row->legal_obligation_id === null ? null : (int) $row->legal_obligation_id,
                'citations' => ($row->ruleVersion?->citations ?? collect())->map(static fn ($one): array => [
                    'source' => $one->sourceVersion?->source?->name,
                    'source_ar' => $one->sourceVersion?->source?->name_ar ?? $one->sourceVersion?->source?->name,
                    'version' => $one->sourceVersion?->version_label,
                    'article' => $one->article_note ?? $one->sourceVersion?->article_section,
                ])->values()->all(),
            ],
            Words::CONTRACT => [
                'counterparty' => $this->people ? $row->counterparty : LegalFactKey::MASK,
                'counterparty_withheld' => ! $this->people,
                'document' => $this->evidence->document($row->agreement),
                'document_version' => (int) $row->agreement_document_version,
                'clause' => $row->clause,
            ],
            Words::PLATFORM_RULE => [
                'platform' => $row->platform,
                'document_reference' => $row->document_reference,
                'document_title' => $row->document_title,
                'document_version' => $row->document_version,
                'document_dated_on' => $row->document_dated_on?->toDateString(),
                'document_retrieved_on' => $row->document_retrieved_on?->toDateString(),
            ],
            Words::INTERNAL_POLICY => [
                'approved_by_name' => $row->approved_by_name,
                'approved_on' => $row->approved_on?->toDateString(),
                'policy' => $row->policy === null ? null : [
                    ...RecordDisclosure::brief($row->policy), 'version' => (int) $row->policy->version,
                ],
            ],
            default => ['issuer' => $row->issuer],
        };
    }

    /** @return array<string, mixed> */
    private function assessment(ComplianceAssessment $one, int $currentId): array
    {
        $words = Words::statusLabels()[$one->outcome];

        return [
            'id' => (int) $one->id,
            'outcome' => $one->outcome,
            'outcome_label' => $words['en'],
            'outcome_label_ar' => $words['ar'],
            'assessed_on' => $one->assessed_on->toDateString(),
            'assessed_by' => $one->assessed_by_name,
            'note' => $one->note,
            'policy_record_id' => $one->policy_record_id === null ? null : (int) $one->policy_record_id,
            'rule_version_id' => $one->legal_rule_version_id === null ? null : (int) $one->legal_rule_version_id,
            'is_current' => (int) $one->id === $currentId,
            'evidence' => $one->evidence->map(fn (ComplianceEvidence $row): array => $this->evidence->line($row))->values()->all(),
        ];
    }
}
