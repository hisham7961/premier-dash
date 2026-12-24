<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Profile\ChangeLog;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\LegalBankOpening;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use App\Models\Task;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The work of forming a company or closing one, step by step, each finished by its proof.
 *
 * It decides nothing in law and starts nothing outside. A step is done when the paper, the decision
 * or the registration that shows it is on file, and finishing every step moves no company: that is
 * the registrar's proof and `Promotion`, or the registrar's proof and the entity's own state.
 *
 * Who does a step and by when is one task on the shared board, so nothing is owed here that its
 * owner does not see with the rest of their work.
 */
final class LifecycleCases
{
    /** The registrations an authority still has on its books. */
    private const ON_THE_BOOKS = ['active', 'suspended'];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly TaskBoard $board,
        private readonly ChangeLog $changes = new ChangeLog,
    ) {}

    /**
     * @param  array<string, mixed>  $input  kind, opened_on, note, and `steps` where the order differs
     * @return array{0: ?LegalLifecycleCase, 1: list<string>}
     */
    public function open(int $entityId, array $input, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($input, $by): array {
            $kind = is_string($input['kind'] ?? null) ? $input['kind'] : '';
            $openedOn = self::text($input, 'opened_on') ?? (new EntityClock)->today($entity)->toDateString();
            $steps = is_array($input['steps'] ?? null) && $input['steps'] !== [] ? array_values($input['steps']) : LifecyclePlan::stepsOf($kind);
            $problems = match (true) {
                ! in_array($kind, LegalLifecycleCase::KINDS, true) => ['unknown:kind'],
                $kind === LegalLifecycleCase::INCORPORATION && ! $entity->isPlanned() => ['this_company_is_already_formed:kind'],
                $kind === LegalLifecycleCase::DISSOLUTION && $entity->isPlanned() => ['this_company_was_never_formed:kind'],
                $entity->status === 'dissolved' => ['this_company_is_already_dissolved:kind'],
                self::openCase((int) $entity->id, $kind) !== null => ['this_work_is_already_open:kind'],
                default => LifecyclePlan::problemsWith($kind, $steps),
            };
            $problems = [...$problems, ...self::dayProblems($entity, $openedOn, 'opened_on')];

            if ($problems !== []) {
                return [null, $problems];
            }

            /** @var LegalLifecycleCase $case */
            $case = LegalLifecycleCase::query()->create([
                'legal_entity_id' => $entity->id,
                'kind' => $kind,
                'opened_on' => $openedOn,
                'opened_by' => $by->id,
                'note' => self::text($input, 'note'),
            ]);

            foreach ($steps as $index => $step) {
                // Tens, so that a registration found later has somewhere to go.
                $position = ($index + 1) * 10;

                if ($step !== LifecyclePlan::DEREGISTRATION) {
                    $this->add($case, $step, $position);

                    continue;
                }

                foreach (self::onTheBooks((int) $entity->id) as $registration) {
                    $this->add($case, $step, $position, $registration);
                }
            }

            return [$case->refresh(), []];
        });
    }

    /**
     * Who does a step, by when, and how it is going.
     *
     * @param  array<string, mixed>  $input  owner_id, target_on, state, reason
     * @return array{0: ?LegalLifecycleStage, 1: list<string>}
     */
    public function assign(int $entityId, int $stageId, array $input, string $title, User $by): array
    {
        return $this->onStage($entityId, $stageId, function (LegalLifecycleCase $case, LegalLifecycleStage $stage) use ($input, $title, $by): array {
            $state = self::text($input, 'state');
            $owner = is_numeric($input['owner_id'] ?? null)
                ? User::query()->where('is_active', true)->whereKey((int) $input['owner_id'])->first()
                : null;
            $problems = array_values(array_filter([
                $case->isOpen() ? null : 'the_work_is_closed:stage',
                $stage->isSettled() ? 'the_step_is_finished:stage' : null,
                ($input['owner_id'] ?? null) !== null && $owner === null ? 'unknown:owner_id' : null,
                $state === null || in_array($state, Task::LIVE, true) ? null : 'unknown:state',
                // Asked of the person named. A step on the list of somebody who cannot open the
                // company is a step nobody is doing.
                ...array_map(
                    static fn (string $why): string => $why.':owner_id',
                    $owner === null ? [] : WorkHolder::problems($owner, (int) $case->legal_entity_id),
                ),
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $target = array_key_exists('target_on', $input) ? self::text($input, 'target_on') : null;
            $task = $stage->tasks()->whereIn('state', Task::LIVE)->first();

            if ($target !== null && ! Statement::isDate($target)) {
                return [null, ['not_a_date:target_on']];
            }

            if ($task === null) {
                [$task, $problems] = $this->board->openFor(
                    $stage, Task::LIFECYCLE_STAGE, ['title' => $title, 'target_on' => $target], $by, $owner,
                );
            } else {
                if ($owner !== null && (int) $task->assigned_to !== (int) $owner->id) {
                    [, $problems] = $this->board->assign($task, $owner, $by);
                }

                if ($problems === [] && array_key_exists('target_on', $input)) {
                    [, $problems] = $this->board->setTarget($task, $target);
                }
            }

            if ($problems === [] && $task !== null && $state !== null && $state !== $task->state) {
                [, $problems] = $this->board->move($task, $state, $by, self::text($input, 'reason'));
            }

            return $problems === [] ? [$stage->refresh(), []] : [null, $problems];
        });
    }

    /**
     * How a step ended, with what shows it.
     *
     * A step ended by mistake is corrected with the reason, and what was said first stays in the
     * history. `open` in a correction says the step is not finished after all.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalLifecycleStage, 1: list<string>}
     */
    public function settle(int $entityId, int $stageId, array $input, User $by): array
    {
        return $this->onStage($entityId, $stageId, function (LegalLifecycleCase $case, LegalLifecycleStage $stage) use ($input, $by): array {
            $outcome = self::text($input, 'outcome');
            $correcting = filter_var($input['correction'] ?? false, FILTER_VALIDATE_BOOL);
            $note = self::text($input, 'note');
            $on = self::text($input, 'settled_on') ?? (new EntityClock)->today($case->legalEntity)->toDateString();

            $problems = match (true) {
                $case->closed_as === LegalLifecycleCase::GIVEN_UP, ! $case->isOpen() && ! $correcting => ['the_work_is_closed:stage'],
                $stage->isSettled() && ! $correcting => ['the_step_is_finished:outcome'],
                $correcting && $note === null => ['missing:note'],
                $correcting && $outcome === 'open' => [],
                ! in_array($outcome, LegalLifecycleStage::OUTCOMES, true) => ['unknown:outcome'],
                default => [
                    ...self::dayProblems($case->legalEntity, $on, 'settled_on'),
                    ...$this->endingProblems($case, $stage, (string) $outcome, $note, $input),
                ],
            };

            if ($problems !== []) {
                return [null, array_values(array_unique($problems))];
            }

            $ended = $outcome !== 'open';
            $before = ['outcome' => $stage->outcome, 'settled_on' => $stage->settled_on?->toDateString()];
            $stage->forceFill([
                'outcome' => $ended ? $outcome : null,
                'settled_on' => $ended ? $on : null,
                'settled_by' => $ended ? $by->id : null,
                'note' => $note,
                'evidence_document_id' => $ended ? self::id($input, 'evidence_document_id') : null,
                'legal_governance_act_id' => $ended ? self::id($input, 'legal_governance_act_id') : null,
                'legal_bank_opening_id' => $ended ? self::id($input, 'legal_bank_opening_id') : null,
                // The registration a step ends is what the step is. One it obtained is its proof.
                ...($stage->stage === LifecyclePlan::DEREGISTRATION ? [] : [
                    'legal_entity_registration_id' => $ended ? self::id($input, 'legal_entity_registration_id') : null,
                ]),
            ])->save();

            $this->changes->write(
                $case->legalEntity, LegalEntityChange::LIFECYCLE_STAGE, (int) $stage->id, (string) $stage->stage,
                $correcting ? LegalEntityChange::CORRECTED : LegalEntityChange::RECORDED,
                new Statement($on, sourceNote: $note, evidenceDocumentId: $stage->evidence_document_id, causedByActId: $stage->legal_governance_act_id),
                // Finishing a step registers nobody and ends nothing. What it cites already has.
                $by, material: false,
                before: $before, after: ['outcome' => $stage->outcome, 'settled_on' => $stage->settled_on?->toDateString()],
            );

            $this->finishTheTask($stage, $by);
            $this->closeWhenDone($case, $by);

            return [$stage->refresh(), []];
        });
    }

    /**
     * The work is stopped, and says why. What was finished stays as it was finished.
     *
     * @return array{0: ?LegalLifecycleCase, 1: list<string>}
     */
    public function giveUp(int $entityId, int $caseId, ?string $reason, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($caseId, $reason, $by): array {
            $case = LegalLifecycleCase::query()->where('legal_entity_id', $entity->id)->whereKey($caseId)->lockForUpdate()->first();
            $problems = match (true) {
                $case === null => ['unknown:record'],
                ! $case->isOpen() => ['the_work_is_closed:reason'],
                $reason === null || trim($reason) === '' => ['missing:reason'],
                default => [],
            };

            if ($problems !== [] || $case === null) {
                return [null, $problems];
            }

            foreach ($case->stages as $stage) {
                foreach ($stage->tasks()->whereIn('state', Task::LIVE)->get() as $task) {
                    $this->board->move($task, Task::CANCELLED, $by);
                }
            }

            $case->forceFill([
                'closed_on' => max((new EntityClock)->today($entity)->toDateString(), $case->opened_on->toDateString()),
                'closed_as' => LegalLifecycleCase::GIVEN_UP,
                'closed_by' => $by->id,
                'closing_note' => trim((string) $reason),
            ])->save();

            return [$case->refresh(), []];
        });
    }

    /**
     * A registration somebody recorded while the company is being closed is one more to end.
     */
    public function follow(LegalEntityRegistration $registration): void
    {
        $case = self::openCase((int) $registration->legal_entity_id, LegalLifecycleCase::DISSOLUTION);

        if ($case === null || ! in_array($registration->status, self::ON_THE_BOOKS, true)) {
            return;
        }

        $ends = $case->stages()->where('stage', LifecyclePlan::DEREGISTRATION)->get();

        if ($ends->contains('legal_entity_registration_id', $registration->id)) {
            return;
        }

        $last = $case->stages()->where('stage', 'final_deregistration')->value('position');
        $this->add($case, LifecyclePlan::DEREGISTRATION, (int) ($ends->first()?->position ?? ((int) $last) - 5), $registration);
    }

    /**
     * What keeps a company from being recorded as dissolved: the registrations still on an
     * authority's books that nobody said why to leave, and the steps of the open work to close it.
     *
     * @return array{registrations: list<LegalEntityRegistration>, stages: list<LegalLifecycleStage>}
     */
    public static function inTheWayOfClosing(int $entityId): array
    {
        $left = LegalLifecycleStage::query()
            ->where('legal_entity_id', $entityId)
            ->where('stage', LifecyclePlan::DEREGISTRATION)
            ->where('outcome', LegalLifecycleStage::NOT_NEEDED)
            ->whereHas('case', static fn ($case) => $case->whereNull('closed_as')->orWhere('closed_as', '!=', LegalLifecycleCase::GIVEN_UP))
            ->pluck('legal_entity_registration_id')
            ->all();
        $case = self::openCase($entityId, LegalLifecycleCase::DISSOLUTION);

        return [
            'registrations' => self::onTheBooks($entityId)->whereNotIn('id', $left)->values()->all(),
            // The last one is the registrar's own word on the same decision, which the state asks
            // for itself.
            'stages' => $case === null ? [] : $case->stages
                ->reject(static fn (LegalLifecycleStage $stage): bool => $stage->isSettled() || $stage->stage === 'final_deregistration')
                ->values()->all(),
        ];
    }

    /**
     * The steps that come before this one and are not finished.
     *
     * @return list<LegalLifecycleStage>
     */
    public static function before(LegalLifecycleStage $stage, LegalLifecycleCase $case): array
    {
        return $case->stages
            ->filter(static fn (LegalLifecycleStage $other): bool => $other->position < $stage->position && ! $other->isSettled())
            ->values()->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function endingProblems(LegalLifecycleCase $case, LegalLifecycleStage $stage, string $outcome, ?string $note, array $input): array
    {
        if ($outcome !== LegalLifecycleStage::DONE) {
            return array_values(array_filter([
                $note === null ? 'missing:note' : null,
                $outcome === LegalLifecycleStage::NOT_NEEDED && ! LifecyclePlan::mayBeLeftOut($case->kind, (string) $stage->stage)
                    ? 'this_step_is_what_the_work_is_for:outcome' : null,
                ...$this->paperProblems($stage, $input, required: false),
            ]));
        }

        $early = self::before($stage, $case) === [] ? [] : ['an_earlier_step_is_open:outcome'];

        return [...$early, ...match (LifecyclePlan::proofOf($case->kind, (string) $stage->stage)) {
            LifecyclePlan::PAPER => $this->paperProblems($stage, $input, required: true),
            LifecyclePlan::DECISION => $this->decisionProblems($case, $stage, $input, registered: false),
            LifecyclePlan::REGISTERED_DECISION => $this->decisionProblems($case, $stage, $input, registered: true),
            LifecyclePlan::REGISTRATION => $this->registrationProblems($stage, $input),
            LifecyclePlan::ENDED_REGISTRATION => $this->endedProblems($stage, $input),
            LifecyclePlan::OPEN_ACCOUNT => $this->accountProblems($stage, $input),
        }];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function paperProblems(LegalLifecycleStage $stage, array $input, bool $required): array
    {
        $id = self::id($input, 'evidence_document_id');

        return match (true) {
            $id === null => $required ? ['needs_a_paper:evidence_document_id'] : [],
            ! LegalDocument::query()->openToWhoeverAsks([$stage->evidence_document_id])
                ->where('legal_entity_id', $stage->legal_entity_id)->whereKey($id)->exists() => ['unknown:evidence_document_id'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function decisionProblems(LegalLifecycleCase $case, LegalLifecycleStage $stage, array $input, bool $registered): array
    {
        $id = self::id($input, 'legal_governance_act_id');
        $paper = $this->paperProblems($stage, $input, required: false);

        if ($id === null) {
            return [...$paper, 'needs_a_decision:legal_governance_act_id'];
        }

        $act = LegalGovernanceAct::query()->where('legal_entity_id', $stage->legal_entity_id)->whereKey($id)->first();
        $problem = match (true) {
            $act === null => 'unknown:legal_governance_act_id',
            ! in_array($act->kind, LifecyclePlan::decisionsFor($case->kind, (string) $stage->stage), true),
            // Going to sleep is a change of state as well, and it closes nothing.
            $act->kind === GovernanceActKind::LIFECYCLE_TRANSITION && ($act->particulars['to_status'] ?? null) !== 'dissolved' => 'that_decision_cannot_cause_this:legal_governance_act_id',
            $act->record_state !== LegalGovernanceAct::RECORDED || $act->superseded_by_act_id !== null => 'act_is_not_recorded:legal_governance_act_id',
            ! $registered => null,
            ! $act->isRegistered() => 'no_authority_has_registered_it:legal_governance_act_id',
            Promotion::provenBy($act)?->evidence_document_id === null => 'the_proof_has_no_paper:legal_governance_act_id',
            default => null,
        };

        return $problem === null ? $paper : [...$paper, $problem];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function registrationProblems(LegalLifecycleStage $stage, array $input): array
    {
        $id = self::id($input, 'legal_entity_registration_id');
        $registration = $id === null ? null
            : LegalEntityRegistration::query()->where('legal_entity_id', $stage->legal_entity_id)->whereKey($id)->first();
        // One the finished step names has proved it. That it ended since does not undo the step, and
        // must not keep a wrong day or a wrong paper from being put right.
        $hasProvedIt = $stage->outcome === LegalLifecycleStage::DONE && (int) $stage->legal_entity_registration_id === $id;

        return [...$this->paperProblems($stage, $input, required: false), ...match (true) {
            $id === null => ['needs_a_registration:legal_entity_registration_id'],
            $registration === null => ['unknown:legal_entity_registration_id'],
            ! LegalRegistrationKind::isTax((string) $registration->kind) => ['that_is_not_a_tax_registration:legal_entity_registration_id'],
            $registration->status !== 'active' && ! $hasProvedIt => ['that_registration_is_not_in_force:legal_entity_registration_id'],
            default => [],
        }];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function endedProblems(LegalLifecycleStage $stage, array $input): array
    {
        $registration = LegalEntityRegistration::query()
            ->where('legal_entity_id', $stage->legal_entity_id)->whereKey($stage->legal_entity_registration_id)->first();

        return match (true) {
            $registration === null => ['unknown:legal_entity_registration_id'],
            in_array($registration->status, self::ON_THE_BOOKS, true) => ['the_registration_is_still_open:outcome'],
            // The paper is on the registration, or it is given here.
            $registration->evidence_document_id !== null => $this->paperProblems($stage, $input, required: false),
            default => $this->paperProblems($stage, $input, required: true),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function accountProblems(LegalLifecycleStage $stage, array $input): array
    {
        $id = self::id($input, 'legal_bank_opening_id');
        $opening = $id === null ? null
            : LegalBankOpening::query()->where('legal_entity_id', $stage->legal_entity_id)->whereKey($id)->first();

        return [...$this->paperProblems($stage, $input, required: false), ...match (true) {
            $id === null => ['needs_an_open_account:legal_bank_opening_id'],
            $opening === null => ['unknown:legal_bank_opening_id'],
            $opening->status !== LegalBankOpening::OPENED => ['the_bank_has_not_opened_it:legal_bank_opening_id'],
            default => [],
        }];
    }

    private function add(LegalLifecycleCase $case, string $step, int $position, ?LegalEntityRegistration $registration = null): void
    {
        LegalLifecycleStage::query()->create([
            'legal_entity_id' => $case->legal_entity_id,
            'legal_lifecycle_case_id' => $case->id,
            'stage' => $step,
            'position' => $position,
            'legal_entity_registration_id' => $registration?->id,
        ]);
    }

    private function finishTheTask(LegalLifecycleStage $stage, User $by): void
    {
        $to = match ($stage->outcome) {
            LegalLifecycleStage::DONE => Task::DONE,
            LegalLifecycleStage::NOT_NEEDED => Task::CANCELLED,
            // Refused is not finished: somebody still has it to do again.
            default => null,
        };

        if ($to === null) {
            return;
        }

        foreach ($stage->tasks()->whereIn('state', Task::LIVE)->get() as $task) {
            $this->board->move($task, $to, $by);
        }
    }

    private function closeWhenDone(LegalLifecycleCase $case, User $by): void
    {
        /** @var Collection<int, LegalLifecycleStage> $stages */
        $stages = $case->stages()->get();
        $done = $stages->isNotEmpty() && $stages->every(static fn (LegalLifecycleStage $stage): bool => $stage->isSettled());

        if ($done === ! $case->isOpen()) {
            return;
        }

        $last = $stages->max(static fn (LegalLifecycleStage $stage): string => (string) $stage->settled_on?->toDateString());

        $case->forceFill($done
            // Work written down after it was finished ends no earlier than it was opened here.
            ? ['closed_on' => max((string) $last, $case->opened_on->toDateString()), 'closed_as' => LegalLifecycleCase::FINISHED, 'closed_by' => $by->id]
            : ['closed_on' => null, 'closed_as' => null, 'closed_by' => null])->save();
    }

    private static function openCase(int $entityId, string $kind): ?LegalLifecycleCase
    {
        return LegalLifecycleCase::query()->where('legal_entity_id', $entityId)->where('kind', $kind)->whereNull('closed_on')->first();
    }

    /** @return Collection<int, LegalEntityRegistration> */
    private static function onTheBooks(int $entityId): Collection
    {
        return LegalEntityRegistration::query()
            ->with(['jurisdiction', 'authority'])
            ->where('legal_entity_id', $entityId)
            ->whereIn('status', self::ON_THE_BOOKS)
            ->orderBy('id')->get()->toBase();
    }

    /**
     * @template T
     *
     * @param  Closure(LegalEntity): array{0: ?T, 1: list<string>}  $work
     * @return array{0: ?T, 1: list<string>}
     */
    private function onEntity(int $entityId, Closure $work): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        return DB::transaction(static function () use ($entityId, $work): array {
            $entity = LegalEntity::query()->whereKey($entityId)->lockForUpdate()->first();

            return $entity instanceof LegalEntity ? $work($entity) : [null, ['unknown:legal_entity']];
        });
    }

    /**
     * @param  Closure(LegalLifecycleCase, LegalLifecycleStage): array{0: ?LegalLifecycleStage, 1: list<string>}  $work
     * @return array{0: ?LegalLifecycleStage, 1: list<string>}
     */
    private function onStage(int $entityId, int $stageId, Closure $work): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($stageId, $work): array {
            $stage = LegalLifecycleStage::query()->where('legal_entity_id', $entity->id)->whereKey($stageId)->first();
            $case = $stage === null ? null
                : LegalLifecycleCase::query()->with(['stages', 'legalEntity'])->whereKey($stage->legal_lifecycle_case_id)->first();

            return $stage === null || $case === null ? [null, ['unknown:record']] : $work($case, $stage);
        });
    }

    /** @return list<string> */
    private static function dayProblems(LegalEntity $entity, string $day, string $field): array
    {
        return match (true) {
            ! Statement::isDate($day) => ['not_a_date:'.$field],
            (new EntityClock)->isYetToCome($entity, $day) => ['not_yet:'.$field],
            default => [],
        };
    }

    /** @param  array<string, mixed>  $input */
    private static function text(array $input, string $field): ?string
    {
        return is_string($input[$field] ?? null) && trim($input[$field]) !== '' ? trim($input[$field]) : null;
    }

    /** @param  array<string, mixed>  $input */
    private static function id(array $input, string $field): ?int
    {
        return is_numeric($input[$field] ?? null) ? (int) $input[$field] : null;
    }
}
