<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\EntityPeople;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Models\ComplianceAssessment;
use App\Models\ComplianceControl;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of requirements a person records, and of what anybody concluded about any of them.
 *
 * A status is moved in two ways only. An assessment says met or not met, naming who looked, when and
 * at what; a person may also say a requirement is blocked, and by what. Attaching a document is
 * neither, so it leaves the status alone.
 */
final readonly class ComplianceRequirements
{
    /** The columns only one class of source may fill, so no class can borrow another's authority. */
    private const PROVENANCE = [
        Words::STATUTE => ['legal_rule_version_id'],
        Words::CONTRACT => ['counterparty', 'agreement_document_id', 'clause'],
        Words::PLATFORM_RULE => [
            'platform', 'document_reference', 'document_title', 'document_version',
            'document_dated_on', 'document_retrieved_on',
        ],
        Words::INTERNAL_POLICY => ['approved_by_name', 'approved_on', 'policy_record_id'],
        Words::GUIDANCE => ['issuer'],
    ];

    private const NEEDED = [
        Words::STATUTE => ['legal_rule_version_id'],
        Words::CONTRACT => ['counterparty', 'agreement_document_id'],
        Words::PLATFORM_RULE => ['platform', 'document_reference', 'document_retrieved_on'],
        Words::INTERNAL_POLICY => ['approved_by_name', 'approved_on'],
        Words::GUIDANCE => ['issuer'],
    ];

    public function __construct(
        private LegalEntityContext $entities,
        private ModuleRules $rules,
        private EvidenceLinks $evidence,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceRequirement|null, 1: list<string>}
     */
    public function record(LegalEntity $entity, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $entity->id)) {
            return [null, ['unknown:legal_entity']];
        }

        $class = $input['source_class'] ?? null;

        if (! is_string($class) || ! in_array($class, Words::SOURCE_CLASSES, true)) {
            return [null, ['unknown:source_class']];
        }

        $problems = [];
        $module = $input['module_key'] ?? null;

        if (! is_string($module) || ! ComplianceModuleRegistry::exists($module)) {
            $problems[] = 'unknown:module_key';
        }

        if (blank($input['title'] ?? null)) {
            $problems[] = 'required:title';
        }

        foreach (self::PROVENANCE as $owner => $columns) {
            foreach ($columns as $column) {
                if ($owner !== $class && filled($input[$column] ?? null)) {
                    $problems[] = 'not_for_this_source:'.$column;
                }
            }
        }

        foreach (self::NEEDED[$class] as $column) {
            if (blank($input[$column] ?? null)) {
                $problems[] = 'required:'.$column;
            }
        }

        [$provenance, $more] = $problems === []
            ? $this->provenance($entity, $class, $input)
            : [[], []];

        $problems = [...$problems, ...$more, ...$this->sharedProblems($entity, $input)];

        $applies = $input['applicability'] ?? Words::APPLIES;

        if (! in_array($applies, [Words::APPLIES, Words::DOES_NOT_APPLY], true)) {
            $problems[] = 'unknown:applicability';
        }

        if ($applies === Words::DOES_NOT_APPLY && blank($input['applicability_reason'] ?? null)) {
            $problems[] = 'required:applicability_reason';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $row = ComplianceRequirement::query()->create([
            'legal_entity_id' => $entity->id,
            'module_key' => $module,
            'source_class' => $class,
            'origin' => Words::ENTERED,
            'title' => trim((string) $input['title']),
            'title_ar' => self::text($input['title_ar'] ?? null),
            'detail' => self::text($input['detail'] ?? null),
            'detail_ar' => self::text($input['detail_ar'] ?? null),
            'compliance_record_id' => $input['compliance_record_id'] ?? null,
            'jurisdiction_id' => $input['jurisdiction_id'] ?? null,
            'applicability' => $applies,
            'applicability_reason' => self::text($input['applicability_reason'] ?? null),
            'status' => $applies === Words::APPLIES ? Words::UNKNOWN : Words::NOT_APPLICABLE,
            'owner_user_id' => $input['owner_user_id'] ?? null,
            'due_on' => $input['due_on'] ?? null,
            'next_review_on' => $input['next_review_on'] ?? null,
            'is_binding' => $class !== Words::GUIDANCE,
            'recorded_by' => $by->id,
            ...$provenance,
        ]);

        $this->audit->log('legal.requirement.recorded', $row, [
            'status' => ['from' => null, 'to' => $row->status],
        ], $this->context($row), $by);

        return [$row->refresh(), []];
    }

    /**
     * Change who owns it, when it is due, whether it is blocked, and, where a person recorded it,
     * what it says and whether it applies.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceRequirement|null, 1: list<string>}
     */
    public function revise(ComplianceRequirement $row, array $input, User $by): array
    {
        $entity = $row->legalEntity;

        if (! $entity instanceof LegalEntity || ! $this->entities->isGranted((int) $row->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($row->retired_at !== null) {
            return [null, ['retired']];
        }

        $problems = $this->sharedProblems($entity, $input);

        if ($row->isDerived()) {
            foreach (['title', 'title_ar', 'applicability', 'applicability_reason', 'jurisdiction_id', 'compliance_record_id'] as $column) {
                if (array_key_exists($column, $input)) {
                    $problems[] = 'decided_by_the_rule:'.$column;
                }
            }
        }

        if (array_key_exists('due_on', $input) && $row->due_rule_version_id !== null) {
            $problems[] = 'decided_by_the_rule:due_on';
        }

        [$changes, $more] = $this->statusChange($row, $input);
        $problems = [...$problems, ...$more];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        foreach (['title', 'title_ar', 'detail', 'detail_ar'] as $column) {
            if (array_key_exists($column, $input)) {
                $changes[$column] = self::text($input[$column]);
            }
        }

        if (array_key_exists('title', $changes) && $changes['title'] === null) {
            return [null, ['required:title']];
        }

        foreach (['owner_user_id', 'due_on', 'next_review_on'] as $column) {
            if (array_key_exists($column, $input)) {
                $changes[$column] = $input[$column];
            }
        }

        $before = $row->status;
        $row->fill($changes);

        if (! $row->isDirty()) {
            return [$row, []];
        }

        $changed = array_keys($row->getDirty());
        $row->save();

        $this->audit->log(
            $before === $row->status ? 'legal.requirement.revised' : 'legal.requirement.status_changed',
            $row,
            $before === $row->status ? [] : ['status' => ['from' => $before, 'to' => $row->status]],
            [...$this->context($row), 'changed' => $changed],
            $by,
        );

        return [$row->refresh(), []];
    }

    /**
     * Record what somebody concluded, and let the requirement rest on it.
     *
     * An assessment older than the one the requirement already rests on is kept as history and
     * moves nothing: yesterday's conclusion does not replace today's because it was typed later.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceAssessment|null, 1: list<string>}
     */
    public function assess(ComplianceRequirement $row, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $row->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = [];
        $outcome = $input['outcome'] ?? null;
        $documents = array_values(array_unique(array_map(intval(...), (array) ($input['document_ids'] ?? []))));

        if ($row->retired_at !== null) {
            $problems[] = 'retired';
        }

        if ($row->applicability !== Words::APPLIES) {
            // Nobody can say a duty is met before somebody has said it is owed.
            $problems[] = 'applicability:'.$row->applicability;
        }

        if (! is_string($outcome) || ! in_array($outcome, Words::OUTCOMES, true)) {
            $problems[] = 'unknown:outcome';
        }

        if (blank($input['note'] ?? null)) {
            $problems[] = 'required:note';
        }

        $on = $input['assessed_on'] ?? null;

        if (! is_string($on) || $on === '') {
            $problems[] = 'required:assessed_on';
        } elseif ((new EntityClock)->isYetToCome($row->loadMissing('legalEntity')->legalEntity, CarbonImmutable::parse($on)->toDateString())) {
            $problems[] = 'in_the_future:assessed_on';
        }

        if ($outcome === Words::MET && $documents === []) {
            $problems[] = 'required:document_ids';
        }

        $policyId = $input['policy_record_id'] ?? null;

        if ($row->policy_record_id !== null && $policyId === null) {
            $problems[] = 'required:policy_record_id';
        }

        if ($policyId !== null && ! $this->policyOf((int) $row->legal_entity_id, (int) $policyId)) {
            $problems[] = 'unknown:policy_record_id';
        }

        foreach ($documents as $documentId) {
            if ($this->evidence->documentOf((int) $row->legal_entity_id, $documentId) === null) {
                $problems[] = 'unknown:legal_document';
            }
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $assessment = DB::transaction(function () use ($row, $input, $by, $outcome, $on, $policyId, $documents): ComplianceAssessment {
            $assessment = ComplianceAssessment::query()->create([
                'legal_entity_id' => $row->legal_entity_id,
                'compliance_requirement_id' => $row->id,
                'outcome' => $outcome,
                'assessed_on' => $on,
                'assessed_by' => $by->id,
                'assessed_by_name' => self::text($input['assessed_by_name'] ?? null) ?? $by->name,
                'policy_record_id' => $policyId,
                'legal_rule_version_id' => $row->legal_rule_version_id,
                'note' => trim((string) $input['note']),
                'recorded_at' => now(),
            ]);

            foreach ($documents as $documentId) {
                $this->evidence->link($assessment, $documentId, null, $by);
            }

            $before = $row->status;

            if ($row->last_reviewed_on !== null && $row->last_reviewed_on->toDateString() > $on) {
                $this->audit->log('legal.requirement.assessed', $row, [], [
                    ...$this->context($row), 'assessment_id' => (int) $assessment->id, 'older_than_the_current_one' => true,
                ], $by);

                return $assessment;
            }

            $row->forceFill([
                'current_assessment_id' => $assessment->id,
                'status' => $outcome,
                'status_reason' => null,
                'last_reviewed_on' => $on,
                'next_review_on' => $input['next_review_on'] ?? $row->next_review_on,
            ])->save();

            $this->audit->log('legal.requirement.assessed', $row, [
                'status' => ['from' => $before, 'to' => $row->status],
            ], [...$this->context($row), 'assessment_id' => (int) $assessment->id], $by);

            return $assessment;
        });

        return [$assessment->refresh(), []];
    }

    /** @return list<string> */
    public function linkControl(ComplianceRequirement $row, int $controlId, User $by): array
    {
        if (! $this->entities->isGranted((int) $row->legal_entity_id)) {
            return ['unknown:legal_entity'];
        }

        $control = ComplianceControl::query()
            ->where('legal_entity_id', $row->legal_entity_id)
            ->find($controlId);

        if (! $control instanceof ComplianceControl) {
            return ['unknown:compliance_control'];
        }

        $row->controls()->syncWithoutDetaching([
            $control->id => ['legal_entity_id' => $row->legal_entity_id, 'linked_by' => $by->id],
        ]);

        $this->audit->log('legal.requirement.control_linked', $row, [], [
            ...$this->context($row), 'compliance_control_id' => (int) $control->id,
        ], $by);

        return [];
    }

    /** @return list<string> */
    public function unlinkControl(ComplianceRequirement $row, int $controlId, User $by): array
    {
        if (! $this->entities->isGranted((int) $row->legal_entity_id)) {
            return ['unknown:legal_entity'];
        }

        if ($row->controls()->detach($controlId) === 0) {
            return ['unknown:compliance_control'];
        }

        $this->audit->log('legal.requirement.control_unlinked', $row, [], [
            ...$this->context($row), 'compliance_control_id' => $controlId,
        ], $by);

        return [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function provenance(LegalEntity $entity, string $class, array $input): array
    {
        if ($class === Words::STATUTE) {
            return $this->fromRule($entity, (string) $input['module_key'], (int) $input['legal_rule_version_id']);
        }

        if ($class === Words::CONTRACT) {
            $document = $this->evidence->documentOf((int) $entity->id, (int) $input['agreement_document_id']);

            return $document === null ? [[], ['unknown:agreement_document_id']] : [[
                'counterparty' => trim((string) $input['counterparty']),
                'agreement_document_id' => $document->id,
                'agreement_document_version' => (int) $document->version,
                'clause' => self::text($input['clause'] ?? null),
            ], []];
        }

        if ($class === Words::PLATFORM_RULE) {
            $problems = in_array($input['platform'], Words::PLATFORMS, true) ? [] : ['unknown:platform'];

            if (blank($input['document_version'] ?? null) && blank($input['document_dated_on'] ?? null)) {
                $problems[] = 'required:document_version';
            }

            return [[
                'platform' => $input['platform'],
                'document_reference' => trim((string) $input['document_reference']),
                'document_title' => self::text($input['document_title'] ?? null),
                'document_version' => self::text($input['document_version'] ?? null),
                'document_dated_on' => $input['document_dated_on'] ?? null,
                'document_retrieved_on' => $input['document_retrieved_on'],
            ], $problems];
        }

        if ($class === Words::INTERNAL_POLICY) {
            $policy = $input['policy_record_id'] ?? null;

            return $policy !== null && ! $this->policyOf((int) $entity->id, (int) $policy)
                ? [[], ['unknown:policy_record_id']]
                : [[
                    'approved_by_name' => trim((string) $input['approved_by_name']),
                    'approved_on' => $input['approved_on'],
                    'policy_record_id' => $policy,
                ], []];
        }

        return [['issuer' => trim((string) $input['issuer'])], []];
    }

    /**
     * A law is recorded from the approved rule that states it, in a country that reaches the entity.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function fromRule(LegalEntity $entity, string $module, int $versionId): array
    {
        $today = (new EntityClock)->date($entity);

        foreach ($this->rules->jurisdictionsOf($entity, $today, $module) as $jurisdictionId) {
            foreach ($this->rules->governing($jurisdictionId, $today, owned: false) as [$rule, $version]) {
                if ((int) $version->id === $versionId) {
                    return [[
                        'legal_rule_id' => $rule->id,
                        'legal_rule_version_id' => $version->id,
                        'jurisdiction_id' => $jurisdictionId,
                    ], []];
                }
            }
        }

        return [[], ['unknown:legal_rule_version_id']];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function statusChange(ComplianceRequirement $row, array $input): array
    {
        $changes = [];
        $applies = $input['applicability'] ?? null;

        if ($applies !== null && ! $row->isDerived()) {
            if (! in_array($applies, [Words::APPLIES, Words::DOES_NOT_APPLY], true)) {
                return [[], ['unknown:applicability']];
            }

            if ($applies === Words::DOES_NOT_APPLY && blank($input['applicability_reason'] ?? null)) {
                return [[], ['required:applicability_reason']];
            }

            if ($applies !== $row->applicability) {
                $changes = [
                    'applicability' => $applies,
                    'applicability_reason' => self::text($input['applicability_reason'] ?? null),
                    'status' => match (true) {
                        $applies === Words::DOES_NOT_APPLY => Words::NOT_APPLICABLE,
                        $row->current_assessment_id !== null => Words::NEEDS_REVIEW,
                        default => Words::UNKNOWN,
                    },
                    'status_reason' => $applies === Words::APPLIES && $row->current_assessment_id !== null
                        ? Words::APPLIES_AGAIN : null,
                ];
            }
        }

        $status = $input['status'] ?? null;

        if ($status === null || $status === $row->status) {
            return [$changes, []];
        }

        if (in_array($status, Words::OUTCOMES, true)) {
            return [[], ['needs_an_assessment:'.$status]];
        }

        if ($status === Words::BLOCKED) {
            if ($row->applicability === Words::DOES_NOT_APPLY) {
                return [[], ['applicability:'.$row->applicability]];
            }

            return blank($input['status_reason'] ?? null)
                ? [[], ['required:status_reason']]
                : [[...$changes, 'status' => Words::BLOCKED, 'status_reason' => trim((string) $input['status_reason'])], []];
        }

        // Out of blocked, back to where it stood: never to a conclusion nobody has drawn again.
        if ($row->status === Words::BLOCKED && in_array($status, [Words::UNKNOWN, Words::NEEDS_REVIEW], true)) {
            return [[
                ...$changes,
                'status' => $row->current_assessment_id === null ? Words::UNKNOWN : Words::NEEDS_REVIEW,
                'status_reason' => null,
            ], []];
        }

        if ($status === Words::NEEDS_REVIEW && $row->current_assessment_id !== null) {
            return [[...$changes, 'status' => Words::NEEDS_REVIEW, 'status_reason' => self::text($input['status_reason'] ?? null)], []];
        }

        return [[], ['cannot_move:'.$row->status.':'.(is_string($status) ? $status : '')]];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function sharedProblems(LegalEntity $entity, array $input): array
    {
        $problems = [];

        if (filled($input['owner_user_id'] ?? null) && ! EntityPeople::includes((int) $entity->id, (int) $input['owner_user_id'])) {
            $problems[] = 'unknown:owner_user_id';
        }

        if (filled($input['jurisdiction_id'] ?? null) && ! Jurisdiction::query()->whereKey((int) $input['jurisdiction_id'])->exists()) {
            $problems[] = 'unknown:jurisdiction_id';
        }

        if (filled($input['compliance_record_id'] ?? null) && ! ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->whereKey((int) $input['compliance_record_id'])
            ->exists()) {
            $problems[] = 'unknown:compliance_record_id';
        }

        return $problems;
    }

    private function policyOf(int $entityId, int $recordId): bool
    {
        return ComplianceRecord::query()
            ->where('legal_entity_id', $entityId)
            ->ofKind('published_policy')
            ->whereKey($recordId)
            ->exists();
    }

    /** @return array<string, mixed> */
    private function context(ComplianceRequirement $row): array
    {
        return [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'module' => $row->module_key,
            'source_class' => $row->source_class,
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
