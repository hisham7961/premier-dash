<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Evidence\EvidenceDisclosure;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Domain\Legal\Modules\Workflows\ComplianceWorkflows;
use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary as Words;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceWorkflow;
use App\Models\ComplianceWorkflowRun;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\ComplianceWorkflowStep;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A sequence of steps the business defines once and follows every time, with proof at each step that asks for it. */
class ComplianceWorkflowController extends Controller
{
    use AnswersForCompliance;

    private const RUN_WITH = [
        'workflow', 'record', 'requirement', 'obligation.rule', 'steps.owner:id,name', 'steps.carriedOutBy:id,name',
        'steps.approval.decider:id,name', 'steps.evidence.document.attachment',
    ];

    private const WORKFLOW_WITH = [
        'owner:id,name', 'steps.owner:id,name', 'runs.steps', 'runs.record', 'runs.requirement', 'runs.obligation.rule',
    ];

    public function __construct(
        private readonly ComplianceWorkflows $workflows,
        private readonly EvidenceLinks $evidence,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $rows = ComplianceWorkflow::query()
            ->where('legal_entity_id', $entity->id)
            ->when(! $request->boolean('include_retired'), fn ($q) => $q->active())
            ->with(self::WORKFLOW_WITH)
            ->orderBy('id')
            ->get();
        $reader = $this->reader($request);

        return response()->json([
            'data' => $rows->map(fn (ComplianceWorkflow $workflow): array => $this->workflow($workflow, $reader))->all(),
            'meta' => ['legal_entity_id' => (int) $entity->id, 'words' => self::words()],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], ...self::sharedRules()]);
        [$workflow, $problems] = $this->workflows->define($entity, $data, $this->reader($request));

        return $workflow === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->workflow($workflow->load(self::WORKFLOW_WITH), $this->reader($request))], 201);
    }

    public function update(Request $request, LegalEntity $entity, ComplianceWorkflow $workflow): JsonResponse
    {
        $this->sameEntity($entity, $workflow);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'max:16'],
            ...self::sharedRules(),
        ]);

        [$revised, $problems] = $this->workflows->revise($workflow, $data, $this->reader($request));

        return $revised === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->workflow($revised->load(self::WORKFLOW_WITH), $this->reader($request))]);
    }

    public function start(Request $request, LegalEntity $entity, ComplianceWorkflow $workflow): JsonResponse
    {
        $this->sameEntity($entity, $workflow);

        $data = $request->validate([
            'started_on' => ['sometimes', 'date_format:Y-m-d'],
            'compliance_record_id' => ['sometimes', 'nullable', 'integer'],
            'compliance_requirement_id' => ['sometimes', 'nullable', 'integer'],
            'legal_obligation_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $on = isset($data['started_on']) ? CarbonImmutable::parse($data['started_on'], BusinessTime::zone()) : BusinessTime::today();
        [$run, $problems] = $this->workflows->start($workflow, $data, $this->reader($request), $on, $this->readableModules($this->reader($request)));

        return $run === null ? $this->refused($problems) : $this->answer($request, $run, 201);
    }

    public function run(Request $request, LegalEntity $entity, ComplianceWorkflowRun $run): JsonResponse
    {
        $this->sameEntity($entity, $run);

        return $this->answer($request, $run);
    }

    /** Take a step as far as it may go: carried out, agreed by somebody else where asked, then done. */
    public function complete(Request $request, LegalEntity $entity, ComplianceWorkflowRunStep $step): JsonResponse
    {
        $this->sameEntity($entity, $step);

        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:4000']]);
        [$moved, $problems] = $this->workflows->complete($step, $data['note'] ?? null, $this->reader($request));

        return $moved === null || $problems !== [] ? $this->refused($problems) : $this->answer($request, $moved->run);
    }

    public function attach(Request $request, LegalEntity $entity, ComplianceWorkflowRunStep $step): JsonResponse
    {
        $this->sameEntity($entity, $step);

        $data = $request->validate([
            'legal_document_id' => ['required', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ($step->state !== Words::CURRENT) {
            // What a second person is looking at, or already agreed to, does not change under them.
            return $this->refused(['not_its_turn:'.$step->state]);
        }

        [$link, $problems] = $this->evidence->link($step, (int) $data['legal_document_id'], $data['note'] ?? null, $this->reader($request));

        return $link === null ? $this->refused($problems) : $this->answer($request, $step->run, 201);
    }

    public function stop(Request $request, LegalEntity $entity, ComplianceWorkflowRun $run): JsonResponse
    {
        $this->sameEntity($entity, $run);

        $data = $request->validate(['stopped_because' => ['required', 'string', 'max:2000']]);
        [$stopped, $problems] = $this->workflows->stop($run, $data['stopped_because'], $this->reader($request));

        return $stopped === null ? $this->refused($problems) : $this->answer($request, $stopped);
    }

    private function answer(Request $request, ComplianceWorkflowRun $run, int $status = 200): JsonResponse
    {
        $run->unsetRelations()->load(self::RUN_WITH);
        $documents = EvidenceDisclosure::visibleTo($this->reader($request));

        $body = [
            'data' => [
                ...$this->runLine($run, $this->reader($request)),
                'workflow' => ['id' => (int) $run->workflow->id, 'title' => $run->workflow->title, 'title_ar' => $run->workflow->title_ar ?? $run->workflow->title],
                'stopped_because' => $run->stopped_because,
                'steps' => $run->steps->map(fn (ComplianceWorkflowRunStep $step): array => $this->step($step, $documents))->all(),
            ],
            'meta' => ['legal_entity_id' => (int) $run->legal_entity_id, 'words' => self::words()],
        ];

        return $status === 201 ? response()->json($body, 201) : response()->json($body);
    }

    /** @return array<string, mixed> */
    private function workflow(ComplianceWorkflow $workflow, User $reader): array
    {
        $runs = $workflow->runs->sortByDesc('id');

        return [
            'id' => (int) $workflow->id,
            'module' => $workflow->module_key,
            'title' => $workflow->title,
            'title_ar' => $workflow->title_ar ?? $workflow->title,
            'purpose' => $workflow->purpose,
            'status' => $workflow->status,
            'recurrence' => $workflow->recurrence,
            'starts_on' => $workflow->starts_on?->toDateString(),
            'owner' => self::person($workflow->owner),
            'steps' => $workflow->steps->map(static fn (ComplianceWorkflowStep $step): array => [
                'position' => (int) $step->position,
                'title' => $step->title,
                'title_ar' => $step->title_ar ?? $step->title,
                'detail' => $step->detail,
                'due_offset_days' => (int) $step->due_offset_days,
                'owner' => self::person($step->owner),
                'evidence_wanted' => $step->evidence_wanted,
                'needs_approval' => (bool) $step->needs_approval,
            ])->all(),
            'running' => $runs->filter(static fn (ComplianceWorkflowRun $run): bool => $run->isRunning())->count(),
            'runs' => $runs->take(12)->map(fn (ComplianceWorkflowRun $run): array => $this->runLine($run, $reader))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function runLine(ComplianceWorkflowRun $run, User $reader): array
    {
        $now = $run->steps->first(static fn (ComplianceWorkflowRunStep $step): bool => in_array($step->state, [Words::CURRENT, Words::AWAITING_APPROVAL], true));

        return [
            'id' => (int) $run->id,
            'state' => $run->state,
            'started_on' => $run->started_on->toDateString(),
            'period' => $run->slot,
            'about' => $this->about($run, $reader),
            'ended_at' => $run->ended_at?->toIso8601String(),
            'done' => $run->steps->where('state', Words::DONE)->count(),
            'of' => $run->steps->count(),
            'now' => $now === null || ! $run->isRunning() ? null : [
                'title' => $now->title,
                'title_ar' => $now->title_ar ?? $now->title,
                'due_on' => $now->due_on?->toDateString(),
                'overdue' => $now->due_on !== null && $now->due_on->toDateString() < BusinessTime::today()->toDateString(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function step(ComplianceWorkflowRunStep $step, EvidenceDisclosure $documents): array
    {
        return [
            'id' => (int) $step->id,
            'position' => (int) $step->position,
            'title' => $step->title,
            'title_ar' => $step->title_ar ?? $step->title,
            'detail' => $step->detail,
            'state' => $step->state,
            'due_on' => $step->due_on?->toDateString(),
            'owner' => self::person($step->owner),
            'evidence_wanted' => $step->evidence_wanted,
            'needs_approval' => (bool) $step->needs_approval,
            'evidence' => $step->evidence->map(fn (ComplianceEvidence $row): array => $documents->line($row))->all(),
            'note' => $step->note,
            'carried_out_by' => $step->carriedOutBy?->name,
            'carried_out_at' => $step->carried_out_at?->toIso8601String(),
            'approval' => $step->approval === null ? null : [
                'id' => (int) $step->approval->id,
                'status' => $step->approval->status,
                'decided_by' => $step->approval->decider?->name,
                'decided_at' => $step->approval->decided_at?->toIso8601String(),
                'note' => $step->approval->decision_note,
            ],
            'done_at' => $step->done_at?->toIso8601String(),
        ];
    }

    /**
     * What this time through is about. An entry or a requirement of an area the reader may not open
     * is said to exist and is not named.
     *
     * @return array<string, mixed>|null
     */
    private function about(ComplianceWorkflowRun $run, User $reader): ?array
    {
        [$subject, $row, $en, $ar] = match (true) {
            $run->record !== null => ['record', $run->record, $run->record->label, $run->record->label_ar],
            $run->requirement !== null => ['requirement', $run->requirement, $run->requirement->title, $run->requirement->title_ar],
            // One entered by hand has no rule, and its key is all there is to call it by.
            $run->obligation !== null => ['obligation', $run->obligation, $run->obligation->rule->title ?? $run->obligation->obligation_key, $run->obligation->rule?->title_ar],
            default => [null, null, null, null],
        };

        if ($row === null) {
            return null;
        }

        $module = $subject === 'obligation' ? null : (string) $row->module_key;
        $withheld = $module !== null && ! in_array($module, $this->readableModules($reader), true);

        return [
            'subject' => $subject,
            'id' => $withheld ? null : (int) $row->id,
            'module' => $withheld ? null : $module,
            'title' => $withheld ? LegalFactKey::MASK : $en,
            'title_ar' => $withheld ? LegalFactKey::MASK : ($ar ?? $en),
            // The same duty falls due every quarter, so its period is part of its name.
            'period_start' => $subject === 'obligation' ? $row->period_start?->toDateString() : null,
            'period_end' => $subject === 'obligation' ? $row->period_end?->toDateString() : null,
            'withheld' => $withheld,
        ];
    }

    /** @return array{id: int, name: string}|null */
    private static function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => (int) $user->id, 'name' => (string) $user->name];
    }

    /** @return array<string, list<array<string, string>>> */
    private static function words(): array
    {
        return [
            'recurrences' => self::choices(Words::recurrenceLabels()),
            'run_states' => self::choices(Words::runLabels()),
            'step_states' => self::choices(Words::stepLabels()),
        ];
    }

    /** @return array<string, list<string>> */
    private static function sharedRules(): array
    {
        return [
            'module_key' => ['sometimes', 'nullable', 'string', 'max:48'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'purpose' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'recurrence' => ['sometimes', 'nullable', 'string', 'max:16'],
            'starts_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'owner_user_id' => ['sometimes', 'nullable', 'integer'],
            'steps' => ['sometimes', 'array', 'max:'.ComplianceWorkflows::MOST_STEPS],
            'steps.*' => ['array'],
            'steps.*.title' => ['nullable', 'string', 'max:255'],
            'steps.*.title_ar' => ['nullable', 'string', 'max:255'],
            'steps.*.detail' => ['nullable', 'string', 'max:4000'],
            'steps.*.due_offset_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'steps.*.owner_user_id' => ['nullable', 'integer'],
            'steps.*.evidence_wanted' => ['nullable', 'string', 'max:255'],
            'steps.*.needs_approval' => ['nullable', 'boolean'],
        ];
    }
}
