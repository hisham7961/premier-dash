<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Status\ObligationJudge;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\LegalObligation;
use App\Models\LegalObligationEscalation;
use App\Models\LegalObligationEvaluation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Who has a duty in hand, how far they have got, and who was asked to step in.
 *
 * None of it says whether the duty was met. Work moving forward is not evidence, and a filing marked
 * as handed in is a person saying so: this platform hands nothing in.
 */
final readonly class ObligationDesk
{
    /**
     * Where the work may go from where it is. Closing has its own act, because it takes a reason.
     *
     * @var array<string, list<string>>
     */
    public const STEPS = [
        LegalObligation::DRAFT => [LegalObligation::ASSIGNED, LegalObligation::IN_PROGRESS],
        LegalObligation::ASSIGNED => [LegalObligation::IN_PROGRESS],
        LegalObligation::IN_PROGRESS => [LegalObligation::SUBMITTED],
        LegalObligation::SUBMITTED => [LegalObligation::ACCEPTED, LegalObligation::REJECTED],
        LegalObligation::REJECTED => [LegalObligation::IN_PROGRESS, LegalObligation::REMEDIED],
        LegalObligation::REMEDIED => [LegalObligation::ACCEPTED, LegalObligation::REJECTED],
        LegalObligation::ACCEPTED => [],
        LegalObligation::CLOSED => [],
    ];

    public function __construct(private AuditLogger $audit, private ObligationJudge $judge) {}

    /** @return array{0: ?LegalObligation, 1: list<string>} */
    public function assign(LegalObligation $obligation, User $to, User $by, ?string $note = null): array
    {
        if ($obligation->lifecycle_state === LegalObligation::CLOSED) {
            return [null, ['the_obligation_is_closed']];
        }

        $problems = WorkHolder::problems($to, (int) $obligation->legal_entity_id);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($obligation, $to, $by, $note): array {
            $before = [
                'owner_id' => $obligation->owner_id === null ? null : (int) $obligation->owner_id,
                'lifecycle_state' => (string) $obligation->lifecycle_state,
            ];

            if ($before['owner_id'] === (int) $to->id) {
                return [$obligation, []];
            }

            $obligation->forceFill([
                'owner_id' => $to->id,
                'assigned_by' => $by->id,
                'assigned_at' => CarbonImmutable::now(),
                'lifecycle_state' => $before['lifecycle_state'] === LegalObligation::DRAFT
                    ? LegalObligation::ASSIGNED
                    : $before['lifecycle_state'],
            ])->save();

            $this->record('legal.obligation_assigned', $obligation, $before, $by, $note);

            return [$this->takenUp($obligation, $by), []];
        });
    }

    /** @return array{0: ?LegalObligation, 1: list<string>} */
    public function progress(LegalObligation $obligation, string $state, User $by, ?string $note = null): array
    {
        if (! in_array($state, self::STEPS[$obligation->lifecycle_state] ?? [], true)) {
            return [null, ['the_work_cannot_go_there_from_here:'.$obligation->lifecycle_state.'>'.$state]];
        }

        if ($state === LegalObligation::ASSIGNED && $obligation->owner_id === null) {
            return [null, ['nobody_is_named']];
        }

        return DB::transaction(function () use ($obligation, $state, $by, $note): array {
            $before = ['lifecycle_state' => (string) $obligation->lifecycle_state];
            $obligation->forceFill(['lifecycle_state' => $state])->save();
            $this->record('legal.obligation_progressed', $obligation, $before, $by, $note);

            return [$this->takenUp($obligation, $by), []];
        });
    }

    /**
     * A duty of an earlier period that nothing was recorded about is somebody's now, so how it stands
     * follows from its date and its proof like any other's. Of every other nothing changes here.
     */
    private function takenUp(LegalObligation $obligation, User $by): LegalObligation
    {
        return $obligation->isUntold()
            ? $this->judge->judge($obligation, LegalObligationEvaluation::TAKEN_UP, $by)
            : $obligation;
    }

    /**
     * Ask somebody to step in. The person who holds the duty keeps it.
     *
     * @return array{0: ?LegalObligationEscalation, 1: list<string>}
     */
    public function escalate(LegalObligation $obligation, User $to, User $by, string $reason): array
    {
        $reason = trim($reason);
        $problems = $obligation->lifecycle_state === LegalObligation::CLOSED
            ? ['the_obligation_is_closed']
            : [...($reason === '' ? ['an_escalation_says_why'] : []), ...WorkHolder::problems($to, (int) $obligation->legal_entity_id)];

        if ($problems === [] && $obligation->escalations()->whereNull('answered_at')->where('raised_to', $to->id)->exists()) {
            $problems = ['they_were_already_asked'];
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($obligation, $to, $by, $reason): array {
            $escalation = LegalObligationEscalation::query()->create([
                'legal_obligation_id' => $obligation->id,
                'legal_entity_id' => $obligation->legal_entity_id,
                'raised_at' => CarbonImmutable::now(),
                'raised_by' => $by->id,
                'raised_to' => $to->id,
                'reason' => $reason,
            ]);

            // Why somebody was asked is kept with the asking.
            $this->record('legal.obligation_escalated', $obligation, [], $by, null, [
                'escalation_id' => (int) $escalation->id,
                'raised_to' => (int) $to->id,
            ]);

            return [$escalation, []];
        });
    }

    /**
     * The person asked says they have it. Nobody else may say it for them.
     *
     * @return array{0: ?LegalObligationEscalation, 1: list<string>}
     */
    public function answer(LegalObligationEscalation $escalation, User $by, ?string $note = null): array
    {
        return DB::transaction(function () use ($escalation, $by, $note): array {
            $row = LegalObligationEscalation::query()
                ->with('obligation')
                ->whereKey($escalation->id)
                ->lockForUpdate()
                ->first();

            if (! $row instanceof LegalObligationEscalation || $row->answered_at !== null) {
                return [null, ['it_was_already_answered']];
            }

            if ($row->raised_to !== null && (int) $row->raised_to !== (int) $by->id) {
                return [null, ['somebody_else_was_asked']];
            }

            $row->forceFill(['answered_at' => CarbonImmutable::now(), 'answered_by' => $by->id])->save();
            $this->record('legal.obligation_escalation_answered', $row->obligation, [], $by, $note, [
                'escalation_id' => (int) $row->id,
            ]);

            return [$row, []];
        });
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $context
     */
    private function record(
        string $action,
        LegalObligation $obligation,
        array $before,
        User $by,
        ?string $reason,
        array $context = [],
    ): void {
        $changes = [];

        foreach ($before as $field => $was) {
            $is = $obligation->getAttribute($field);
            $is = $is === null || $field !== 'owner_id' ? $is : (int) $is;

            if ($is !== $was) {
                $changes[$field] = ['from' => $was, 'to' => $is];
            }
        }

        $this->audit->log(
            $action,
            $obligation,
            $changes,
            array_filter(
                ['reason' => $reason, 'legal_entity_id' => (int) $obligation->legal_entity_id, ...$context],
                static fn (mixed $value): bool => $value !== null,
            ),
            $by,
            ObligationJudge::companyOf($obligation),
        );
    }
}
