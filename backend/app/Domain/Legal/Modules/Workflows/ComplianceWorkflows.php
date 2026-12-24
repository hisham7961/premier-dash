<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Workflows;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary as Words;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Support\HeldRow;
use App\Models\Approval;
use App\Models\ComplianceEvidence;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\ComplianceWorkflow;
use App\Models\ComplianceWorkflowRun;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\ComplianceWorkflowStep;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Defining a workflow, opening it, and moving it one step at a time.
 *
 * A step moves when what it asked for is there: the document where it wants one, and the agreement
 * of a second person where it wants that. The database refuses a step marked done without them, so
 * no later caller can wave one through.
 */
final readonly class ComplianceWorkflows
{
    public const MOST_STEPS = 30;

    public function __construct(
        private LegalEntityContext $entities,
        private ApprovalGate $approvals,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceWorkflow|null, 1: list<string>}
     */
    public function define(LegalEntity $entity, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $entity->id)) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = [...$this->problemsWith((int) $entity->id, $input), ...$this->problemsWithSteps((int) $entity->id, $input['steps'] ?? [])];

        if ($problems !== []) {
            return [null, $problems];
        }

        $workflow = DB::transaction(function () use ($entity, $input, $by): ComplianceWorkflow {
            $workflow = ComplianceWorkflow::query()->create([
                'legal_entity_id' => $entity->id,
                'recorded_by' => $by->id,
                'status' => Words::ACTIVE,
                ...$this->columns($input),
            ]);

            $this->writeSteps($workflow, $input['steps']);
            $this->audit->log('legal.workflow.defined', $workflow, [], $this->context($workflow), $by);

            return $workflow;
        });

        return [$workflow->refresh(), []];
    }

    /**
     * Change the definition. A run under way keeps the steps it began with.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceWorkflow|null, 1: list<string>}
     */
    public function revise(ComplianceWorkflow $workflow, array $input, User $by): array
    {
        if (! $this->entities->isGranted((int) $workflow->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = [
            ...$this->problemsWith((int) $workflow->legal_entity_id, [...$workflow->only(['title', 'module_key', 'recurrence', 'starts_on']), ...$input]),
            ...(array_key_exists('steps', $input) ? $this->problemsWithSteps((int) $workflow->legal_entity_id, $input['steps']) : []),
        ];

        if (isset($input['status']) && ! in_array($input['status'], Words::WORKFLOW_STATUSES, true)) {
            $problems[] = 'unknown:status';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::transaction(function () use ($workflow, $input, $by): void {
            $before = $workflow->status;
            $workflow->fill([...$this->columns($input), ...array_intersect_key($input, ['status' => true])])->save();

            if (array_key_exists('steps', $input)) {
                $workflow->steps()->delete();
                $this->writeSteps($workflow, $input['steps']);
            }

            $this->audit->log('legal.workflow.revised', $workflow, $before === $workflow->status ? [] : [
                'status' => ['from' => $before, 'to' => $workflow->status],
            ], [...$this->context($workflow), 'steps_changed' => array_key_exists('steps', $input)], $by);
        });

        return [$workflow->refresh(), []];
    }

    /**
     * Open a run because somebody asked for one now.
     *
     * @param  array<string, mixed>  $about  What it is about: a record, a requirement or an obligation.
     * @param  list<string>  $open  The areas this person may read. What is in another one is not known to them.
     * @return array{0: ComplianceWorkflowRun|null, 1: list<string>}
     */
    public function start(ComplianceWorkflow $workflow, array $about, User $by, CarbonImmutable $on, array $open): array
    {
        if (! $this->entities->isGranted((int) $workflow->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($workflow->status !== Words::ACTIVE) {
            return [null, ['not_active']];
        }

        $problems = $this->problemsWithSubject((int) $workflow->legal_entity_id, $about, $open);

        return $problems === [] ? $this->open($workflow, $about, $by, $on) : [null, $problems];
    }

    /**
     * With a slot it is the one run of that period, whoever gets there first.
     *
     * @param  array<string, mixed>  $about
     * @return array{0: ComplianceWorkflowRun|null, 1: list<string>}
     */
    private function open(ComplianceWorkflow $workflow, array $about, ?User $by, CarbonImmutable $on, ?string $slot = null): array
    {
        return DB::transaction(function () use ($workflow, $about, $by, $on, $slot): array {
            $row = [
                'legal_entity_id' => $workflow->legal_entity_id,
                'compliance_workflow_id' => $workflow->id,
                'slot' => $slot,
                'started_on' => $on->toDateString(),
                'state' => Words::RUNNING,
                'compliance_record_id' => $about['compliance_record_id'] ?? null,
                'compliance_requirement_id' => $about['compliance_requirement_id'] ?? null,
                'legal_obligation_id' => $about['legal_obligation_id'] ?? null,
                'started_by' => $by?->id,
            ];

            if ($slot === null) {
                $run = ComplianceWorkflowRun::query()->create($row);
            } else {
                // The unique slot is the claim: whoever inserts it opens the period, once.
                $claimed = ComplianceWorkflowRun::query()->insertOrIgnore([[...$row, 'created_at' => now(), 'updated_at' => now()]]);

                if ($claimed === 0) {
                    return [null, ['already_open_for_this_period']];
                }

                $run = ComplianceWorkflowRun::query()
                    ->where('compliance_workflow_id', $workflow->id)->where('slot', $slot)->firstOrFail();
            }

            foreach ($workflow->steps as $step) {
                $run->steps()->create([
                    'legal_entity_id' => $run->legal_entity_id,
                    'position' => $step->position,
                    'title' => $step->title,
                    'title_ar' => $step->title_ar,
                    'detail' => $step->detail,
                    'owner_user_id' => $step->owner_user_id ?? $workflow->owner_user_id,
                    'needs_evidence' => $step->needs_evidence,
                    'evidence_wanted' => $step->evidence_wanted,
                    'needs_approval' => $step->needs_approval,
                    'due_on' => $on->addDays($step->due_offset_days)->toDateString(),
                    'state' => (int) $step->position === 1 ? Words::CURRENT : Words::WAITING,
                ]);
            }

            $this->audit->log('legal.workflow.run_opened', $run, [
                'state' => ['from' => null, 'to' => $run->state],
            ], [...$this->context($workflow), 'slot' => $slot], $by);

            return [$run->refresh(), []];
        });
    }

    /**
     * Open whatever is due this period for one entity's recurring workflows.
     *
     * A period nobody opened a run in is not made up afterwards: a check that did not happen in
     * March did not happen, and a run dated March would say that it had.
     */
    public function openWhatIsDue(LegalEntity $entity, CarbonImmutable $today): int
    {
        $opened = 0;

        $due = ComplianceWorkflow::query()
            ->where('legal_entity_id', $entity->id)
            ->active()
            ->whereNotNull('recurrence')
            ->whereDate('starts_on', '<=', $today->toDateString())
            ->with('steps')
            ->get();

        foreach ($due as $workflow) {
            $first = CarbonImmutable::parse($workflow->starts_on->toDateString(), $today->getTimezone());
            $opens = Words::opensOn((string) $workflow->recurrence, $first, $today);

            if ($today->toDateString() < $opens->toDateString()) {
                continue;
            }

            // Nobody is asking, so there is no grant to check: the workflow itself said when.
            [$run] = $this->open($workflow, [], null, $today, Words::slotFor((string) $workflow->recurrence, $today));
            $opened += $run === null ? 0 : 1;
        }

        return $opened;
    }

    /**
     * Take a step as far as it may go: carried out, then agreed by somebody else where that is
     * asked for, then done, which opens the next.
     *
     * @return array{0: ComplianceWorkflowRunStep|null, 1: list<string>}
     */
    public function complete(ComplianceWorkflowRunStep $step, ?string $note, User $by): array
    {
        if (! $this->entities->isGranted((int) $step->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        return DB::transaction(function () use ($step, $note, $by): array {
            $run = $step->run;

            // The run before its step, here and where it is stopped.
            if ($run !== null) {
                HeldRow::now($run);
            }

            $step = ComplianceWorkflowRunStep::query()->lockForUpdate()->findOrFail($step->id)->setRelation('run', $run);

            if ($run?->isRunning() !== true) {
                return [null, ['the_run_has_ended']];
            }

            return match ($step->state) {
                Words::CURRENT => $this->carryOut($step, $note, $by),
                Words::AWAITING_APPROVAL => $this->settle($step, $by),
                default => [null, ['not_its_turn:'.$step->state]],
            };
        });
    }

    /** @return array{0: ComplianceWorkflowRun|null, 1: list<string>} */
    public function stop(ComplianceWorkflowRun $run, string $because, User $by): array
    {
        if (! $this->entities->isGranted((int) $run->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! $run->isRunning()) {
            return [null, ['the_run_has_ended']];
        }

        if (trim($because) === '') {
            return [null, ['required:stopped_because']];
        }

        return DB::transaction(function () use ($run, $because, $by): array {
            HeldRow::now($run);

            if (! $run->isRunning()) {
                return [null, ['the_run_has_ended']];
            }

            $run->forceFill(['state' => Words::STOPPED, 'ended_at' => now(), 'stopped_because' => trim($because)])->save();
            $this->audit->log('legal.workflow.run_stopped', $run, [
                'state' => ['from' => Words::RUNNING, 'to' => Words::STOPPED],
            ], ['legal_entity_id' => (int) $run->legal_entity_id], $by);

            return [$run->refresh(), []];
        });
    }

    /** @return array<string, mixed> What an approval of a step is bound to, documents included. */
    public static function payloadFor(ComplianceWorkflowRunStep $step): array
    {
        return [
            'run_id' => (int) $step->compliance_workflow_run_id,
            'step_id' => (int) $step->id,
            'position' => (int) $step->position,
            'title' => (string) $step->title,
            'carried_out_by' => $step->carried_out_by === null ? null : (int) $step->carried_out_by,
            'documents' => $step->evidence()->orderBy('id')->get()
                ->map(static fn (ComplianceEvidence $row): array => [
                    (int) $row->legal_document_id, (int) $row->document_version, $row->document_sha256,
                ])->all(),
        ];
    }

    /** @return array{0: ComplianceWorkflowRunStep|null, 1: list<string>} */
    private function carryOut(ComplianceWorkflowRunStep $step, ?string $note, User $by): array
    {
        if ($step->needs_evidence && $step->evidence()->doesntExist()) {
            return [null, ['required:evidence']];
        }

        $step->forceFill([
            'carried_out_by' => $by->id,
            'carried_out_at' => now(),
            'note' => $note === null || trim($note) === '' ? $step->note : trim($note),
        ])->save();

        if (! $step->needs_approval) {
            return $this->finish($step, Words::CURRENT, $by);
        }

        [$approval, $refused] = $this->approvals->request(
            ApprovalOperation::WORKFLOW_STEP_APPROVE,
            $by,
            self::payloadFor($step),
            legalEntityId: (int) $step->legal_entity_id,
            subjectType: ComplianceWorkflowRunStep::class,
            subjectId: (int) $step->id,
            note: $step->note,
        );

        if ($approval === null) {
            return [null, $refused];
        }

        $step->forceFill(['approval_id' => $approval->id, 'state' => Words::AWAITING_APPROVAL])->save();
        $this->noteStep($step, Words::CURRENT, $by);

        return [$step->refresh(), []];
    }

    /** @return array{0: ComplianceWorkflowRunStep|null, 1: list<string>} */
    private function settle(ComplianceWorkflowRunStep $step, User $by): array
    {
        $approval = $step->approval;

        if ($approval?->isPending() === true) {
            return [null, ['waiting_for_approval']];
        }

        if (! $approval instanceof Approval || ! $approval->isApproved()) {
            // Refused, withdrawn or gone: it goes back to whoever has to do it again.
            $step->forceFill(['state' => Words::CURRENT, 'approval_id' => null, 'carried_out_by' => null, 'carried_out_at' => null])->save();
            $this->noteStep($step, Words::AWAITING_APPROVAL, $by);

            return [$step->refresh(), ['not_approved']];
        }

        [$consumed, $refused] = $this->approvals->consume(ApprovalOperation::WORKFLOW_STEP_APPROVE, (int) $approval->id, $by, self::payloadFor($step), 'workflow_step:'.$step->id);

        return $consumed === null || $refused !== [] ? [null, $refused] : $this->finish($step, Words::AWAITING_APPROVAL, $by);
    }

    /** @return array{0: ComplianceWorkflowRunStep|null, 1: list<string>} */
    private function finish(ComplianceWorkflowRunStep $step, string $from, User $by): array
    {
        $step->forceFill(['state' => Words::DONE, 'done_at' => now()])->save();
        $this->noteStep($step, $from, $by);

        $next = ComplianceWorkflowRunStep::query()
            ->where('compliance_workflow_run_id', $step->compliance_workflow_run_id)
            ->where('position', '>', $step->position)
            ->orderBy('position')
            ->first();

        if ($next !== null) {
            $next->forceFill(['state' => Words::CURRENT])->save();
            $this->noteStep($next, Words::WAITING, $by);

            return [$step->refresh(), []];
        }

        $run = $step->run;
        $run?->forceFill(['state' => Words::FINISHED, 'ended_at' => now()])->save();

        if ($run !== null) {
            $this->audit->log('legal.workflow.run_finished', $run, [
                'state' => ['from' => Words::RUNNING, 'to' => Words::FINISHED],
            ], ['legal_entity_id' => (int) $run->legal_entity_id], $by);
        }

        return [$step->refresh(), []];
    }

    private function noteStep(ComplianceWorkflowRunStep $step, string $from, User $by): void
    {
        $this->audit->log('legal.workflow.step_moved', $step, [
            'state' => ['from' => $from, 'to' => $step->state],
        ], ['legal_entity_id' => (int) $step->legal_entity_id, 'run_id' => (int) $step->compliance_workflow_run_id], $by);
    }

    /** @param  list<array<string, mixed>>  $steps */
    private function writeSteps(ComplianceWorkflow $workflow, array $steps): void
    {
        foreach (array_values($steps) as $index => $step) {
            ComplianceWorkflowStep::query()->create([
                'legal_entity_id' => $workflow->legal_entity_id,
                'compliance_workflow_id' => $workflow->id,
                'position' => $index + 1,
                'title' => trim((string) $step['title']),
                'title_ar' => self::text($step['title_ar'] ?? null),
                'detail' => self::text($step['detail'] ?? null),
                'due_offset_days' => (int) ($step['due_offset_days'] ?? 0),
                'owner_user_id' => $step['owner_user_id'] ?? null,
                'needs_evidence' => self::text($step['evidence_wanted'] ?? null) !== null,
                'evidence_wanted' => self::text($step['evidence_wanted'] ?? null),
                'needs_approval' => (bool) ($step['needs_approval'] ?? false),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function columns(array $input): array
    {
        $columns = array_intersect_key($input, array_flip(['module_key', 'recurrence', 'starts_on', 'owner_user_id']));

        foreach (['title', 'title_ar', 'purpose'] as $text) {
            if (array_key_exists($text, $input)) {
                $columns[$text] = self::text($input[$text]);
            }
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function problemsWith(int $entityId, array $input): array
    {
        $problems = [];

        if (blank($input['title'] ?? null)) {
            $problems[] = 'required:title';
        }

        if (blank($input['module_key'] ?? null)) {
            $problems[] = 'required:module_key';
        } elseif (! ComplianceModuleRegistry::exists((string) $input['module_key'])) {
            $problems[] = 'unknown:module_key';
        }

        $recurrence = $input['recurrence'] ?? null;

        if ($recurrence !== null && ! in_array($recurrence, Words::RECURRENCES, true)) {
            $problems[] = 'unknown:recurrence';
        }

        if ($recurrence !== null && blank($input['starts_on'] ?? null)) {
            $problems[] = 'required:starts_on';
        }

        if (filled($input['owner_user_id'] ?? null) && ! WorkHolder::mayBe((int) $input['owner_user_id'], $entityId)) {
            $problems[] = 'unknown:owner_user_id';
        }

        return $problems;
    }

    /** @return list<string> */
    private function problemsWithSteps(int $entityId, mixed $steps): array
    {
        if (! is_array($steps) || $steps === []) {
            return ['required:steps'];
        }

        if (count($steps) > self::MOST_STEPS) {
            return ['too_many_steps:'.self::MOST_STEPS];
        }

        $problems = [];
        $last = 0;

        foreach (array_values($steps) as $index => $step) {
            if (! is_array($step) || blank($step['title'] ?? null)) {
                $problems[] = 'required:steps.'.$index.'.title';

                continue;
            }

            $offset = (int) ($step['due_offset_days'] ?? 0);

            if ($offset < $last) {
                // A step cannot be due before the one it waits for.
                $problems[] = 'before_the_step_it_follows:steps.'.$index.'.due_offset_days';
            }

            $last = max($last, $offset);

            if (filled($step['owner_user_id'] ?? null) && ! WorkHolder::mayBe((int) $step['owner_user_id'], $entityId)) {
                $problems[] = 'unknown:steps.'.$index.'.owner_user_id';
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $about
     * @param  list<string>  $open
     * @return list<string>
     */
    private function problemsWithSubject(int $entityId, array $about, array $open): array
    {
        $named = array_filter([
            'compliance_record_id' => ComplianceRecord::class,
            'compliance_requirement_id' => ComplianceRequirement::class,
            'legal_obligation_id' => LegalObligation::class,
        ], static fn (string $column): bool => filled($about[$column] ?? null), ARRAY_FILTER_USE_KEY);

        if (count($named) > 1) {
            return ['one_subject_only'];
        }

        foreach ($named as $column => $model) {
            $found = $model::query()
                ->where('legal_entity_id', $entityId)
                ->whereKey((int) $about[$column])
                ->when($model !== LegalObligation::class, static fn (Builder $q) => $q->whereIn('module_key', $open))
                ->exists();

            if (! $found) {
                return ['unknown:'.$column];
            }
        }

        return [];
    }

    /** @return array<string, mixed> */
    private function context(ComplianceWorkflow $workflow): array
    {
        return ['legal_entity_id' => (int) $workflow->legal_entity_id, 'module' => $workflow->module_key];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
