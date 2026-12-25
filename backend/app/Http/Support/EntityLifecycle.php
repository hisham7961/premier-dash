<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\LifecycleCases;
use App\Domain\Legal\Governance\LifecyclePlan;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Work\WhoHasIt;
use App\Models\LegalBankOpening;
use App\Models\LegalDocument;
use App\Models\LegalEntityRegistration;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Forming a company, closing one, and asking banks for accounts, as one reader may see them.
 *
 * Where a step stands is read from its own outcome and from its task, and is never kept as a third
 * thing that could disagree with both. A task somebody ticked off is not a step with its proof.
 */
final readonly class EntityLifecycle
{
    /** What everything on a case needs, read once for all of it. */
    private const WITH = [
        'openedBy', 'closedBy', 'stages.settledBy', 'stages.tasks.assignee', 'stages.act',
        'stages.evidenceDocument.'.LegalDocument::FILED_UNDER,
        'stages.bankOpening', 'stages.registration.jurisdiction', 'stages.registration.authority',
        'stages.registration.evidenceDocument.'.LegalDocument::FILED_UNDER, 'stages.registration.verifiedBy',
    ];

    private function __construct(private bool $mayReadParties, private EntityRecords $records, private EntityActs $acts, private ?User $reader) {}

    public static function for(?User $reader): self
    {
        return new self(
            $reader?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true,
            EntityRecords::for($reader),
            EntityActs::for($reader),
            $reader,
        );
    }

    /**
     * @param  iterable<LegalLifecycleCase>  $cases
     * @return list<array<string, mixed>>
     */
    public function cases(iterable $cases): array
    {
        return EloquentCollection::make($cases)->values()->loadMissing(self::WITH)->map(function (LegalLifecycleCase $case): array {
            $stages = $case->stages->map(fn (LegalLifecycleStage $stage): array => $this->stage($stage, $case))->values()->all();

            return [
                'id' => (int) $case->id,
                'kind' => $case->kind,
                ...Words::name('legal_lifecycle.cases.'.$case->kind),
                'state' => $case->closed_as ?? 'open',
                'state_name' => Words::name('legal_lifecycle.states.'.($case->closed_as ?? 'open')),
                'opened_on' => $case->opened_on->toDateString(),
                'opened_by' => $case->openedBy?->name,
                'note' => $case->note,
                'closed_on' => $case->closed_on?->toDateString(),
                'closed_by' => $case->closedBy?->name,
                'closing_note' => $case->closing_note,
                'finished' => count(array_filter($stages, static fn (array $stage): bool => $stage['is_settled'])),
                'stages' => $stages,
                'next' => $case->isOpen() ? $case->stages->first(static fn (LegalLifecycleStage $stage): bool => ! $stage->isSettled())?->id : null,
            ];
        })->all();
    }

    /** @return array<string, mixed> */
    public function case(LegalLifecycleCase $case): array
    {
        return $this->cases([$case])[0];
    }

    /** @return array<string, mixed> */
    public function stage(LegalLifecycleStage $stage, LegalLifecycleCase $case): array
    {
        /** @var Task|null $task */
        $task = $stage->tasks->first(static fn (Task $task): bool => $task->state !== Task::CANCELLED);
        $status = self::statusOf($stage, $task);
        $proof = LifecyclePlan::proofOf($case->kind, (string) $stage->stage);

        return [
            'id' => (int) $stage->id,
            'case_id' => (int) $case->id,
            'key' => $stage->stage,
            ...Words::name('legal_lifecycle.steps.'.$stage->stage),
            'position' => (int) $stage->position,
            'status' => $status,
            'status_name' => Words::name('legal_lifecycle.status.'.$status),
            'is_settled' => $stage->isSettled(),
            'needs' => ['key' => $proof, ...Words::text('legal_lifecycle.proof.'.$proof), 'decisions' => LifecyclePlan::decisionsFor($case->kind, (string) $stage->stage)],
            'may_be_left_out' => LifecyclePlan::mayBeLeftOut($case->kind, (string) $stage->stage),
            'waits_for' => $stage->isSettled() ? [] : array_map(static fn (LegalLifecycleStage $before): array => [
                'id' => (int) $before->id, 'key' => $before->stage, ...Words::name('legal_lifecycle.steps.'.$before->stage),
            ], LifecycleCases::before($stage, $case)),
            'task' => $task === null ? null : [
                'id' => (int) $task->id,
                'state' => $task->state,
                'owner_id' => $task->assigned_to === null ? null : (int) $task->assigned_to,
                'owner' => WhoHasIt::named($task, $this->reader),
                'who_has_it' => WhoHasIt::of($task, $this->reader),
                'due_on' => $task->target_on?->toDateString(),
                'is_late' => ! $stage->isSettled() && $task->target_on !== null
                    && $task->target_on->toDateString() < (new EntityClock)->today($case->loadMissing('legalEntity')->legalEntity)->toDateString(),
                'blocked_reason' => $task->blocked_reason,
            ],
            'outcome' => $stage->outcome,
            'settled_on' => $stage->settled_on?->toDateString(),
            'settled_by' => $stage->settledBy?->name,
            'note' => $stage->note,
            'evidence' => $this->records->paper($stage->evidenceDocument),
            'decision' => $this->acts->summary($stage->act),
            'registration' => $stage->registration === null ? null : $this->records->registration($stage->registration),
            'bank_opening' => $stage->bankOpening === null ? null : $this->opening($stage->bankOpening),
        ];
    }

    /**
     * @param  array{registrations: list<LegalEntityRegistration>, stages: list<LegalLifecycleStage>}  $inTheWay
     * @return array<string, mixed>
     */
    public function inTheWay(array $inTheWay): array
    {
        return [
            'registrations' => $this->records->registrations($inTheWay['registrations']),
            'stages' => array_map(static fn (LegalLifecycleStage $stage): array => [
                'id' => (int) $stage->id, 'key' => $stage->stage, ...Words::name('legal_lifecycle.steps.'.$stage->stage),
            ], $inTheWay['stages']),
        ];
    }

    /**
     * @param  iterable<LegalBankOpening>  $openings
     * @return list<array<string, mixed>>
     */
    public function openings(iterable $openings): array
    {
        return EloquentCollection::make($openings)->values()->map($this->opening(...))->all();
    }

    /**
     * One request to a bank. Which bank, what for and what it answered are protected as the account
     * is: a refusal by a named bank says more about a company than an account number does.
     *
     * @return array<string, mixed>
     */
    public function opening(LegalBankOpening $opening): array
    {
        $opening->loadMissing(['jurisdiction', 'causedByAct']);
        $masked = ! $this->mayReadParties;
        $protect = static fn (?string $said): ?string => $said === null ? null : ($masked ? LegalFactKey::MASK : $said);
        $list = $opening->checklist ?? [];
        $papers = $this->papersOn($opening, $list);

        return [
            'id' => (int) $opening->id,
            'masked' => $masked,
            'bank_name' => $protect($opening->bank_name),
            'purpose' => $protect($opening->purpose),
            'currency' => $opening->currency,
            'jurisdiction_id' => (int) $opening->jurisdiction_id,
            'jurisdiction' => EntityRecords::where($opening->jurisdiction),
            'status' => $opening->status,
            'status_name' => Words::name('legal_lifecycle.bank.'.$opening->status),
            'requested_on' => $opening->requested_on->toDateString(),
            'review_started_on' => $opening->review_started_on?->toDateString(),
            'decided_on' => $opening->decided_on?->toDateString(),
            'decision_reason' => $protect($opening->decision_reason),
            'checklist' => array_map(fn (array $line): array => [
                'what' => $protect($line['what'] ?? null),
                'sent_on' => $line['sent_on'] ?? null,
                // By number only where the paper itself is one this reader is told of.
                'document_id' => isset($papers[(int) ($line['document_id'] ?? 0)]) ? (int) $line['document_id'] : null,
                'document' => $this->records->paper($papers[(int) ($line['document_id'] ?? 0)] ?? null),
            ], $list),
            'still_to_send' => count(array_filter($list, static fn (array $line): bool => ($line['sent_on'] ?? null) === null)),
            'account_fact_id' => $opening->legal_entity_fact_id === null ? null : (int) $opening->legal_entity_fact_id,
            'decision' => $this->acts->summary($opening->causedByAct),
        ];
    }

    /**
     * What the steps of each kind of case are, for somebody about to open one.
     *
     * @return list<array<string, mixed>>
     */
    public static function plans(): array
    {
        return array_map(static fn (string $kind): array => [
            'kind' => $kind,
            ...Words::name('legal_lifecycle.cases.'.$kind),
            'steps' => array_map(static fn (string $step): array => [
                'key' => $step,
                ...Words::name('legal_lifecycle.steps.'.$step),
                'needs' => ['key' => LifecyclePlan::proofOf($kind, $step), ...Words::text('legal_lifecycle.proof.'.LifecyclePlan::proofOf($kind, $step))],
                'may_be_left_out' => LifecyclePlan::mayBeLeftOut($kind, $step) && $step !== LifecyclePlan::DEREGISTRATION,
            ], LifecyclePlan::stepsOf($kind)),
        ], LegalLifecycleCase::KINDS);
    }

    private static function statusOf(LegalLifecycleStage $stage, ?Task $task): string
    {
        return match (true) {
            $stage->isSettled() => (string) $stage->outcome,
            $task?->state === Task::BLOCKED => 'blocked',
            $task?->state === Task::IN_PROGRESS => 'in_progress',
            $stage->outcome === LegalLifecycleStage::REFUSED => LegalLifecycleStage::REFUSED,
            // Ticked off on somebody's list, with nothing here that shows it.
            $task?->state === Task::DONE => 'awaiting_proof',
            default => 'waiting',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @return array<int, LegalDocument>
     */
    private function papersOn(LegalBankOpening $opening, array $list): array
    {
        $ids = array_filter(array_column($list, 'document_id'));

        return $ids === [] ? [] : LegalDocument::query()
            ->where('legal_entity_id', $opening->legal_entity_id)->whereKey($ids)->with(LegalDocument::FILED_UNDER)->get()->keyBy('id')->all();
    }
}
