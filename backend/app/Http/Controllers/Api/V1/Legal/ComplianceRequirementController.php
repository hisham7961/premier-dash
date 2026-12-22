<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Domain\Legal\Modules\Requirements\ComplianceRequirements;
use App\Domain\Legal\Modules\Requirements\RequirementDerivation;
use App\Domain\Legal\Modules\Requirements\RequirementDisclosure;
use App\Domain\Legal\Modules\Requirements\RequirementSummary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Domain\Legal\Work\TaskBoard;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceRequirement;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What one entity has to do, whoever asks for it: a law, a contract, a platform, its own policy.
 *
 * One list with the kind of source on every line, and never one figure over all of them.
 */
class ComplianceRequirementController extends Controller
{
    use AnswersForCompliance;

    public function __construct(
        private readonly ComplianceRequirements $requirements,
        private readonly RequirementDerivation $derivation,
        private readonly EvidenceLinks $evidence,
        private readonly TaskBoard $tasks,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'module' => ['sometimes', 'string', 'in:'.implode(',', array_keys(ComplianceModuleRegistry::every()))],
            'source_class' => ['sometimes', 'string', 'in:'.implode(',', Words::SOURCE_CLASSES)],
            'status' => ['sometimes', 'string', 'in:'.implode(',', Words::STATUSES)],
            'record_id' => ['sometimes', 'integer'],
            'include_retired' => ['sometimes', 'boolean'],
        ]);

        $reader = $this->reader($request);
        $disclosure = RequirementDisclosure::visibleTo($reader);

        $scope = ComplianceRequirement::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('module_key', $this->readableModules($reader))
            ->when($data['module'] ?? null, fn (Builder $q, string $module) => $q->where('module_key', $module))
            ->when($data['record_id'] ?? null, fn (Builder $q, int $id) => $q->where('compliance_record_id', $id))
            ->when(! $request->boolean('include_retired'), fn (Builder $q) => $q->whereNull('retired_at'));

        $rows = (clone $scope)
            ->when($data['source_class'] ?? null, fn (Builder $q, string $class) => $q->where('source_class', $class))
            ->when($data['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->with(RequirementDisclosure::WITH)
            ->get()
            ->sortBy(static fn (ComplianceRequirement $row): array => [
                array_search($row->source_class, Words::SOURCE_CLASSES, true),
                $row->due_on?->toDateString() ?? '9999-12-31',
                (int) $row->id,
            ]);

        // Counted before the class and status are chosen, so the counts beside the choices stand still.
        $all = (clone $scope)->whereNull('retired_at')->get(['id', 'source_class', 'status']);

        return response()->json([
            'data' => $rows->map(fn (ComplianceRequirement $row): array => $disclosure->line($row))->values()->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'count' => $rows->count(),
                'total' => $all->count(),
                'by_source' => RequirementSummary::bySource($all),
                'by_status' => RequirementSummary::counts($all),
                'words' => self::words(),
            ],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        return $this->answer($request, $requirement);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'module_key' => ['required', 'string', 'max:32'],
            'source_class' => ['required', 'string', 'max:24'],
            'title' => ['required', 'string', 'max:255'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'compliance_record_id' => ['sometimes', 'nullable', 'integer'],
            'applicability' => ['sometimes', 'string', 'max:16'],
            'applicability_reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'legal_rule_version_id' => ['sometimes', 'nullable', 'integer'],
            'counterparty' => ['sometimes', 'nullable', 'string', 'max:255'],
            'agreement_document_id' => ['sometimes', 'nullable', 'integer'],
            'clause' => ['sometimes', 'nullable', 'string', 'max:160'],
            'platform' => ['sometimes', 'nullable', 'string', 'max:24'],
            'document_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'document_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'document_version' => ['sometimes', 'nullable', 'string', 'max:64'],
            'document_dated_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'document_retrieved_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'approved_by_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'approved_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'policy_record_id' => ['sometimes', 'nullable', 'integer'],
            'issuer' => ['sometimes', 'nullable', 'string', 'max:255'],
            ...self::sharedRules(),
        ]);

        [$row, $problems] = $this->requirements->record($entity, $data, $this->reader($request));

        return $row === null ? $this->refused($problems) : $this->answer($request, $row, 201);
    }

    public function update(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'applicability' => ['sometimes', 'string', 'max:16'],
            'applicability_reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'string', 'in:'.implode(',', Words::STATUSES)],
            'status_reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ...self::sharedRules(),
        ]);

        [$row, $problems] = $this->requirements->revise($requirement, $data, $this->reader($request));

        return $row === null ? $this->refused($problems) : $this->answer($request, $row);
    }

    /** Say where a requirement stands, on what date, from which documents. */
    public function assess(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:16'],
            'assessed_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['required', 'string', 'max:4000'],
            'assessed_by_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'document_ids' => ['sometimes', 'array', 'max:50'],
            'document_ids.*' => ['integer'],
            'policy_record_id' => ['sometimes', 'nullable', 'integer'],
            'next_review_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        [$assessment, $problems] = $this->requirements->assess($requirement, $data, $this->reader($request));

        return $assessment === null
            ? $this->refused($problems)
            : $this->answer($request, $requirement->refresh(), 201);
    }

    /** Keep a document beside a requirement. It says nothing about whether the requirement is met. */
    public function attach(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        $data = $request->validate([
            'legal_document_id' => ['required', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        [$link, $problems] = $this->evidence->link($requirement, (int) $data['legal_document_id'], $data['note'] ?? null, $this->reader($request));

        return $link === null ? $this->refused($problems) : $this->answer($request, $requirement->refresh(), 201);
    }

    public function detach(Request $request, LegalEntity $entity, ComplianceRequirement $requirement, ComplianceEvidence $evidence): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);
        abort_unless((int) $evidence->compliance_requirement_id === (int) $requirement->id, 404);

        $problems = $this->evidence->unlink($evidence, $this->reader($request));

        return $problems === [] ? $this->answer($request, $requirement->refresh()) : $this->refused($problems);
    }

    public function linkControl(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        $data = $request->validate(['compliance_control_id' => ['required', 'integer']]);
        $problems = $this->requirements->linkControl($requirement, (int) $data['compliance_control_id'], $this->reader($request));

        return $problems === [] ? $this->answer($request, $requirement->refresh(), 201) : $this->refused($problems);
    }

    public function unlinkControl(Request $request, LegalEntity $entity, ComplianceRequirement $requirement, int $control): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        $problems = $this->requirements->unlinkControl($requirement, $control, $this->reader($request));

        return $problems === [] ? $this->answer($request, $requirement->refresh()) : $this->refused($problems);
    }

    /** Ask the approved rules again, now that a fact, a record or a rule has changed. */
    public function derive(Request $request, LegalEntity $entity): JsonResponse
    {
        $summary = $this->derivation->refresh($entity, $this->reader($request));

        return response()->json(['data' => $summary, 'meta' => ['legal_entity_id' => (int) $entity->id]]);
    }

    /** Put the review of a requirement on somebody's task list. */
    public function reviewTask(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        $data = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$task, $problems] = $this->tasks->openFor($requirement, Task::COMPLIANCE_REVIEW, [
            'title' => (string) $requirement->title,
            'detail' => $data['detail'] ?? null,
            'target_on' => $data['target_on'] ?? null,
        ], $this->reader($request), User::query()->findOrFail((int) $data['assigned_to']));

        return $task === null
            ? $this->refused($problems)
            : response()->json(['data' => ['task_id' => (int) $task->id, 'state' => $task->state]], 201);
    }

    /** The words both clients print for what a requirement can say. */
    public static function words(): array
    {
        $list = static fn (array $labels): array => array_map(
            static fn (string $value, array $words): array => ['value' => $value, 'label' => $words['en'], 'label_ar' => $words['ar']],
            array_keys($labels),
            array_values($labels),
        );

        return [
            'source_classes' => $list(Words::sourceLabels()),
            'statuses' => $list(Words::statusLabels()),
            'applicability' => $list(Words::applicabilityLabels()),
            'platforms' => Words::PLATFORMS,
        ];
    }

    private function reachable(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): void
    {
        $this->sameEntity($entity, $requirement);
        abort_unless($this->mayRead($this->moduleOr404((string) $requirement->module_key), $this->reader($request)), 403);
    }

    private function answer(Request $request, ComplianceRequirement $requirement, int $status = 200): JsonResponse
    {
        $requirement->load(RequirementDisclosure::WITH);

        $body = [
            'data' => RequirementDisclosure::visibleTo($this->reader($request))->full($requirement),
            'meta' => ['legal_entity_id' => (int) $requirement->legal_entity_id, 'words' => self::words()],
        ];

        return $status === 201 ? response()->json($body, 201) : response()->json($body);
    }

    /** @return array<string, list<string>> */
    private static function sharedRules(): array
    {
        return [
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'detail_ar' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'owner_user_id' => ['sometimes', 'nullable', 'integer'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'next_review_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
