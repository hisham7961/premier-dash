<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\Approval;
use App\Models\LegalOutwardAttempt;
use App\Models\Task;
use App\Models\User;
use Throwable;

/**
 * The one door through which anything of the legal department could leave this platform.
 *
 * It takes a person who may, an approval of exactly this act, and a connection that is allowed for
 * exactly this destination. There is no such connection, so what it answers is that it is blocked, and
 * by what. A screen, a queued job and the assistant all come to the same door, and each attempt is
 * written down whether or not it came to anything.
 *
 * Nothing waits here to be tried again. What was blocked is over, and trying again is a new attempt.
 */
final class OutwardDoor
{
    public const BLOCKED = 'legal.outward.blocked';

    public const HANDED_OVER = 'legal.outward.handed_over';

    public const NO_ANSWER = 'legal.outward.no_answer';

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly OutwardCarriers $carriers,
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly TaskBoard $tasks,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Do it, if nothing at all is missing.
     *
     * The approval is spent before anything goes out, and the attempt is on record as one with no answer
     * until there is one: whatever happens to this process, nothing goes out twice and nothing that may
     * have gone out is forgotten.
     *
     * @param  OutwardCarrier|null  $carrier  where the thing itself says how it would go, as a filing does
     */
    public function attempt(OutwardAct $act, OutwardCaller $caller, ?OutwardCarrier $carrier = null, ?int $approvalId = null): OutwardAnswer
    {
        $carrier ??= $this->carriers->for($act->operation);
        $reasons = $this->whyNot($act, $caller, $carrier, $approvalId);

        if ($reasons !== [] || $carrier === null || $caller->user === null) {
            return $this->refuse($act, $caller, $reasons, $approvalId);
        }

        $approval = $this->approvalFor($act, $approvalId);
        [$spent, $problems] = $this->approvals->consume((string) AutonomyCatalogue::approvalFor($act->operation), (int) $approval?->id, $caller->user, (array) $act->payload, $this->referenceOf($act));

        if ($spent === null) {
            return $this->refuse($act, $caller, array_map(self::approvalReason(...), $problems), $approvalId);
        }

        $attempt = $this->write($act, $caller, LegalOutwardAttempt::UNKNOWN, [], (int) $spent->id);

        try {
            $answered = $carrier->carry($act);
        } catch (Throwable $e) {
            // The class and never the message, which may quote what was being sent.
            $this->note(self::NO_ANSWER, $attempt, $caller, ['error_class' => $e::class]);
            $this->askWhatBecameOfIt($attempt, $caller->user);

            return new OutwardAnswer($attempt, ['no_answer']);
        }

        $attempt->forceFill(['state' => LegalOutwardAttempt::HANDED_OVER])->save();
        $this->note(self::HANDED_OVER, $attempt, $caller);

        return new OutwardAnswer($attempt, [], $answered);
    }

    /**
     * Everything that keeps the door shut for this act now, in the order somebody would put it right.
     *
     * @return list<string>
     */
    public function whyNot(OutwardAct $act, OutwardCaller $caller, ?OutwardCarrier $carrier = null, ?int $approvalId = null): array
    {
        if (! AutonomyCatalogue::has($act->operation)) {
            return [AutonomyCatalogue::NOT_LISTED];
        }

        if (! AutonomyCatalogue::isOutward($act->operation)) {
            return ['nothing_outside_about_it'];
        }

        $reasons = $caller->isAPerson() ? [] : ['a_person_has_to_do_this'];

        if (AutonomyCatalogue::isNeverDoneHere($act->operation)) {
            return [...$reasons, 'never_done_from_here'];
        }

        $carrier ??= $this->carriers->for($act->operation);

        return array_values(array_unique(array_filter([
            ...$reasons,
            ...($caller->user === null ? [] : $this->whyNotThem($act, $caller->user)),
            ...($carrier === null ? ['no_connector'] : ($caller->user === null ? [] : $carrier->unmet($act, $caller->user))),
            $this->whyNotApproved($act, $approvalId, $caller),
        ])));
    }

    /**
     * Write down that something was turned away, with every reason.
     *
     * For what was refused before it came this far as well: a filing names what is missing about it
     * before anybody is asked for a password, and that is an attempt like any other.
     *
     * @param  list<string>  $reasons
     */
    public function refuse(OutwardAct $act, OutwardCaller $caller, array $reasons, ?int $approvalId = null): OutwardAnswer
    {
        $reasons = $reasons === [] ? ['no_connector'] : array_values(array_unique($reasons));
        $attempt = $this->write($act, $caller, LegalOutwardAttempt::BLOCKED, $reasons, $approvalId);
        $this->note(self::BLOCKED, $attempt, $caller, ['reasons' => $reasons]);

        return new OutwardAnswer($attempt, $reasons);
    }

    /**
     * A piece of work for whoever asked: find out whether it arrived, before anybody tries again.
     *
     * Also called for one whose process was stopped in the middle. Where whoever asked can no longer open
     * it, it stands on the list for whoever can.
     */
    public function askWhatBecameOfIt(LegalOutwardAttempt $attempt, ?User $by): ?Task
    {
        $companyId = $attempt->company_id === null ? null : (int) $attempt->company_id;
        $theirs = $by !== null && WorkHolder::problems($by, (int) $attempt->legal_entity_id, $companyId, Task::OUTWARD_ANSWER) === [] ? $by : null;

        [$task] = $this->tasks->openFor($attempt, Task::OUTWARD_ANSWER, [
            'title' => (string) __('officer.task.find_out_what_became_of_it', [], $by?->locale === 'en' ? 'en' : 'ar'),
            'origin' => Task::BY_A_SCHEDULE,
        ], $theirs, $theirs);

        return $task;
    }

    /** @return list<string> */
    private function whyNotThem(OutwardAct $act, User $user): array
    {
        $approval = AutonomyCatalogue::approvalFor($act->operation);
        $permission = $approval === null ? null : (ApprovalOperation::catalogue()[$approval]['permission'] ?? null);

        return array_values(array_filter([
            ! $user->is_active || $permission === null || ! $user->hasPermission($permission) ? 'not_permitted' : null,
            ! $this->entities->isGranted($act->legalEntityId)
                || ($act->companyId !== null && ! $this->companies->isGranted($act->companyId)) ? 'out_of_reach' : null,
        ]));
    }

    private function whyNotApproved(OutwardAct $act, ?int $approvalId, OutwardCaller $caller): ?string
    {
        if ($act->payload === null) {
            return 'approval_missing';
        }

        $approval = $this->approvalFor($act, $approvalId);
        $sameAct = $approval !== null && ApprovalDigest::matches($act->payload, (string) $approval->payload_digest);

        return match (true) {
            $approval === null => 'approval_missing',
            // One for other words, another sum or an earlier version does not cover this.
            ! $sameAct => $approvalId !== null || $approval->isUsable() ? 'approval_of_something_else' : 'approval_missing',
            $approval->wasConsumed() => 'approval_spent',
            $approval->status !== Approval::APPROVED && $approval->status !== Approval::PENDING => 'approval_ended',
            $approval->hasExpired() => 'approval_expired',
            $approval->status === Approval::PENDING => 'approval_waiting',
            // Whoever gave it and now asks for the act was told above what they may not do themselves.
            (int) $approval->decided_by !== (int) $caller->user?->id && ! $this->approvals->stillGivenBy($approval) => 'approval_giver_may_not_any_more',
            default => null,
        };
    }

    /**
     * The approval this act would be done on: the one that was named, or the last one given for exactly
     * this, or the last one given for this record, which then turns out to be of something else.
     */
    private function approvalFor(OutwardAct $act, ?int $approvalId): ?Approval
    {
        $operation = AutonomyCatalogue::approvalFor($act->operation);

        if ($operation === null || $act->subjectType === null || $act->subjectId === null) {
            return null;
        }

        $asked = Approval::query()
            ->forOperation($operation)
            ->forSubject($act->subjectType, $act->subjectId)
            // One of the same number for another act, or about another record, is not an answer here.
            ->when($approvalId !== null, static fn ($query) => $query->whereKey($approvalId))
            ->orderByRaw('payload_digest = ? desc', [(string) $act->digest()])
            ->orderByRaw('consumed_at is null desc')
            ->orderByRaw("status = 'approved' desc")
            ->orderByDesc('id');

        return $asked->first();
    }

    /** The gate's own word for why an approval could not be spent, as the door says it. */
    private static function approvalReason(string $problem): string
    {
        return match ($problem) {
            'expired' => 'approval_expired',
            'already_consumed' => 'approval_spent',
            'digest_mismatch' => 'approval_of_something_else',
            'not_approved' => 'approval_waiting',
            'approver_may_not_any_more' => 'approval_giver_may_not_any_more',
            default => 'approval_missing',
        };
    }

    /** @param  list<string>  $reasons */
    private function write(OutwardAct $act, OutwardCaller $caller, string $state, array $reasons, ?int $approvalId): LegalOutwardAttempt
    {
        $attempt = new LegalOutwardAttempt;
        $attempt->forceFill([
            'legal_entity_id' => $act->legalEntityId,
            'company_id' => $act->companyId,
            'operation' => mb_substr($act->operation, 0, 64),
            'made_by' => $caller->as,
            'actor_id' => $caller->user?->id,
            'subject_kind' => $act->subjectKind,
            'subject_id' => $act->subjectId,
            // Only one that is really about this act. A number somebody typed is not put on record as an approval.
            'approval_id' => $this->approvalFor($act, $approvalId)?->id,
            'payload_digest' => $act->digest(),
            'destination' => $act->destination === null ? null : mb_substr($act->destination, 0, 190),
            'state' => $state,
            'reasons' => $reasons,
            'attempted_at' => now(),
        ])->save();

        return $attempt;
    }

    /** @param  array<string, mixed>  $more */
    private function note(string $action, LegalOutwardAttempt $attempt, OutwardCaller $caller, array $more = []): void
    {
        $this->audit->log($action, $attempt, ['state' => ['to' => (string) $attempt->state]], [
            'legal_entity_id' => (int) $attempt->legal_entity_id,
            'operation' => (string) $attempt->operation,
            'class' => AutonomyCatalogue::all()[(string) $attempt->operation]['class'] ?? null,
            'made_by' => (string) $attempt->made_by,
            'approval_id' => $attempt->approval_id,
            'payload_digest' => $attempt->payload_digest,
            ...$more,
        ], $caller->user, $attempt->company_id === null ? null : (int) $attempt->company_id);
    }

    private function referenceOf(OutwardAct $act): string
    {
        return 'outward:'.$act->operation.':'.$act->subjectKind.':'.$act->subjectId;
    }
}
