<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Domain\Legal\Modules\Requirements\ComplianceRequirements;
use App\Domain\Legal\Modules\Requirements\RequirementDerivation;
use App\Domain\Legal\Modules\Requirements\RequirementDisclosure;
use App\Domain\Legal\Modules\Requirements\RequirementSummary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkAbout;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Http\Support\ListAcross;
use App\Http\Support\WorkflowRunView;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Task;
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
        return response()->json($this->list($request, $entity));
    }

    /** What is asked of every company that was asked about, the law first and what falls due soonest first in it. */
    public function across(Request $request, ListAcross $lists): JsonResponse
    {
        return $lists->answer(
            $request,
            fn (LegalEntity $entity): array => $this->list($request, $entity),
            static fn (array $row): array => [array_search($row['source_class'], Words::SOURCE_CLASSES, true), $row['due_on'] ?? '9999-12-31', $row['id']],
            counts: ['total', 'by_status', 'names_no_place', 'names_no_activity'],
            same: ['words'],
        );
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function list(Request $request, LegalEntity $entity): array
    {
        $data = $request->validate([
            'module' => ['sometimes', 'string', 'in:'.implode(',', array_keys(ComplianceModuleRegistry::every()))],
            'workspace' => ['sometimes', 'string', 'in:'.implode(',', ComplianceModule::WORKSPACES)],
            'source_class' => ['sometimes', 'string', 'in:'.implode(',', Words::SOURCE_CLASSES)],
            'status' => ['sometimes', 'string', 'in:'.implode(',', Words::STATUSES)],
            'record_id' => ['sometimes', 'integer'],
            'include_retired' => ['sometimes', 'boolean'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $reader = $this->reader($request);
        $disclosure = RequirementDisclosure::visibleTo($reader);
        [$place, $activity] = [$data['jurisdiction_id'] ?? null, $data['activity_code'] ?? null];

        $asked = ComplianceRequirement::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('module_key', $this->readableModules($reader))
            ->when($data['module'] ?? null, fn (Builder $q, string $module) => $q->where('module_key', $module))
            ->when($data['workspace'] ?? null, fn (Builder $q, string $workspace) => $q->whereIn('module_key', array_keys(ComplianceModuleRegistry::in($workspace))))
            ->when($data['record_id'] ?? null, fn (Builder $q, int $id) => $q->where('compliance_record_id', $id))
            ->when(! $request->boolean('include_retired'), fn (Builder $q) => $q->whereNull('retired_at'));
        $scope = (clone $asked)
            ->when($place, fn (Builder $q, int|string $id) => $q->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $id)))
            ->when($activity, fn (Builder $q, string $code) => $q->whereJsonContains('activity_codes', $code));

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

        return [
            'data' => $rows->map(fn (ComplianceRequirement $row): array => $disclosure->line($row))->values()->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'count' => $rows->count(),
                'total' => $all->count(),
                'by_source' => RequirementSummary::bySource($all),
                'by_status' => RequirementSummary::counts($all),
                // Left out by a country or an activity because they name none, and so not ruled out by it.
                'names_no_place' => $place === null ? 0 : (clone $asked)->whereNull('jurisdiction_id')->count(),
                'names_no_activity' => $activity === null ? 0 : (clone $asked)->whereJsonLength('activity_codes', 0)->count(),
                'words' => self::requirementWords(),
            ],
        ];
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
        // No law asks anything of a company that does not exist yet.
        if ($entity->isPlanned()) {
            return $this->refused(['entity_not_formed_yet']);
        }

        $summary = $this->derivation->refresh($entity, $this->reader($request));

        return response()->json(['data' => $summary, 'meta' => ['legal_entity_id' => (int) $entity->id]]);
    }

    /** Put the review of a requirement on somebody's task list. */
    public function reviewTask(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): JsonResponse
    {
        $this->reachable($request, $entity, $requirement);

        [$task, $problems] = $this->openReviewTask($request, $entity, $requirement, (string) $requirement->title, $this->tasks);

        return $task === null
            ? $this->refused($problems)
            : response()->json(['data' => ['task_id' => (int) $task->id, 'state' => $task->state]], 201);
    }

    private function reachable(Request $request, LegalEntity $entity, ComplianceRequirement $requirement): void
    {
        $this->sameEntity($entity, $requirement);
        abort_unless($this->mayRead($this->moduleOr404((string) $requirement->module_key), $this->reader($request)), 403);
    }

    private function answer(Request $request, ComplianceRequirement $requirement, int $status = 200): JsonResponse
    {
        $requirement->load(RequirementDisclosure::WITH);
        $reader = $this->reader($request);

        $body = [
            'data' => RequirementDisclosure::visibleTo($reader)->full($requirement) + [
                // Who was asked to review it, by when, and whether they did.
                'work' => WorkAbout::of($requirement, $reader),
                // The steps begun about it: how far they got and whose turn it is.
                'runs' => WorkflowRunView::about($requirement),
            ],
            'meta' => ['legal_entity_id' => (int) $requirement->legal_entity_id, 'words' => self::requirementWords()],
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
