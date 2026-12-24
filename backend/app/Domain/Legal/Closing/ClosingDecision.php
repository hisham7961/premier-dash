<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\KeepsStepsApart;
use App\Domain\Approvals\MayBeTakenBack;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Support\HeldRow;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\ClosingException;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use LogicException;

/**
 * What a decision about a close means for it: a review, an approval, the second name beside one, a
 * period opened again, and something accepted as missing.
 *
 * Registered with the shared gate, so a decision taken on the approvals page and one taken on the
 * period's own page are checked the same way and leave the same record.
 */
final class ClosingDecision implements DecisionRule, HearsWhenDropped, HoldsItsRecord, KeepsStepsApart, MayBeTakenBack, NamesWhoPrepared
{
    public const REVIEW_RECORDED = 'legal.closing_review_recorded';

    public const REVIEW_REFUSED = 'legal.closing_review_refused';

    public const REVIEW_TAKEN_BACK = 'legal.closing_review_taken_back';

    public const APPROVED = 'legal.closing_approved';

    public const APPROVAL_REFUSED = 'legal.closing_approval_refused';

    public const APPROVAL_TAKEN_BACK = 'legal.closing_approval_taken_back';

    /** One of two approvers has signed. Nothing has changed yet. */
    public const FIRST_SIGNATURE = 'legal.closing_first_signature';

    public const EXCEPTION_ACCEPTED = 'legal.closing_exception_accepted';

    public const EXCEPTION_REFUSED = 'legal.closing_exception_refused';

    public function __construct(
        private readonly ClosingReadiness $readiness,
        private readonly ApprovalGate $approvals,
        private readonly ClosingReopening $reopening,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** The reviewer named on the period may record its review, while they can still read it. */
    public function entrusts(Approval $request, User $by): bool
    {
        if ($request->operation !== ClosingApproval::REVIEW) {
            return false;
        }

        $period = $this->period($request);

        return $period !== null
            && (int) $period->reviewer_id === (int) $by->id
            && ClosingReviewers::canReview($by, $period->book());
    }

    /** Whoever prepared the period decides nothing about it, whether they asked for the decision or not. */
    public function preparers(Approval $request): array
    {
        return $this->period($request)?->preparers() ?? [];
    }

    public function tookAnother(Approval $request, User $by): ?string
    {
        $period = $this->period($request);

        if ($period === null) {
            return null;
        }

        if ($request->operation === ClosingApproval::COUNTERSIGN && (int) ClosingApproval::firstOf($request)?->decided_by === (int) $by->id) {
            return 'you_signed_first';
        }

        return match (ClosingApproval::subjectOf($request)) {
            ClosingApproval::REVIEW => ClosingDuties::whyNotReview($period, $by),
            ClosingApproval::APPROVE => ClosingDuties::whyNotApprove($period, $by),
            // Opening it again and accepting what is missing are two approvers' decisions, and whoever
            // reviewed the period may be one of them: neither signs the period.
            default => ClosingDuties::whyNotDecide($period, $by),
        };
    }

    public function whoTookAnother(Approval $request): array
    {
        $period = $this->period($request);
        $first = $request->operation === ClosingApproval::COUNTERSIGN ? ClosingApproval::firstOf($request)?->decided_by : null;

        return [
            ...($first === null ? [] : [(int) $first]),
            ...($period === null ? [] : ClosingDuties::whoEnteredFigures($period)),
            ...($period === null ? [] : match (ClosingApproval::subjectOf($request)) {
                ClosingApproval::REVIEW => ClosingDuties::whoApproved($period),
                ClosingApproval::APPROVE => ClosingDuties::whoReviewed($period),
                default => [],
            }),
        ];
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $period = $this->period($request);

        if ($period === null) {
            return ['unknown:closing_period'];
        }

        // Sending a request back says nothing about the figures, so there is nothing to compare.
        if ($decision !== Approval::APPROVED) {
            return [];
        }

        if ($request->operation === ClosingApproval::COUNTERSIGN && ! $this->firstStands($request)) {
            return ['first_signature_gone'];
        }

        return match (ClosingApproval::subjectOf($request)) {
            ClosingApproval::REOPEN => $this->againstReopening($period),
            ClosingApproval::EXCEPTION => $this->againstException($period, $request, $by),
            default => $this->againstSigning($period, $request),
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $period = $this->period($decided);

        if ($period === null) {
            return;
        }

        $isTheSecond = $decided->operation === ClosingApproval::COUNTERSIGN;

        if ($decided->isApproved() && ! $isTheSecond && ClosingApproval::approversOf($decided) > 1) {
            $this->askForTheSecond($decided, $period, $by);

            return;
        }

        $first = $isTheSecond ? ClosingApproval::firstOf($decided) : $decided;

        match (ClosingApproval::subjectOf($decided)) {
            ClosingApproval::REVIEW => $this->reviewed($decided, $period, $by),
            ClosingApproval::APPROVE => $this->signed($decided, $first ?? $decided, $period, $by),
            ClosingApproval::REOPEN => $this->reopened($decided, $first ?? $decided, $period, $by),
            ClosingApproval::EXCEPTION => $this->accepted($decided, $period, $by),
            default => null,
        };
    }

    /** A request to accept something as missing that nobody will answer any more is not waiting. */
    public function dropped(Approval $request, ?User $by): void
    {
        $exception = self::exception($request);

        if ($exception === null || $exception->ended_at !== null || $exception->accepted_at !== null) {
            return;
        }

        ClosingExceptions::end($exception, ClosingException::WITHDRAWN, $by);

        $this->audit->log(ClosingExceptions::ENDED, $exception, [
            'closing_period_id' => (int) $exception->closing_period_id,
            'because' => ClosingException::WITHDRAWN,
        ], actor: $by, companyId: $exception->book()->companyId);
    }

    /**
     * The period: its review, its signature, its reopening and what was accepted as missing all meet there.
     *
     * Of books kept here the company comes first. An entry is booked while the company is held for that, so it
     * waits for a signature that has begun and then finds its days closed. Held shared, because a record that
     * only names the company has nothing to wait for.
     */
    public function hold(Approval $request): void
    {
        $period = $this->period($request);

        if ($period === null) {
            return;
        }

        if ($period->company_id === null) {
            LegalEntity::query()->withoutGlobalScopes()->whereKey($period->legal_entity_id)->sharedLock()->first(['id']);
        }

        HeldRow::now($period);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        $period = $this->period($request);

        if ($period === null) {
            return ['unknown:closing_period'];
        }

        if ($act === ApprovalEvent::TAKEN_BACK) {
            // Whether the books moved was asked just now. What somebody else can have signed is asked again.
            return array_values(array_filter([self::whyItStays($request, $period, static fn (): string => (string) $request->subject_version)]));
        }

        if ($act !== Approval::APPROVED) {
            return [];
        }

        if ($request->operation === ClosingApproval::COUNTERSIGN && ! $this->firstStands($request)) {
            return ['first_signature_gone'];
        }

        // What came into books kept here after they were looked at. Those of Odoo can move at any time, and
        // what was signed for them says so by itself.
        if ($period->company_id === null
            && in_array(ClosingApproval::subjectOf($request), [ClosingApproval::REVIEW, ClosingApproval::APPROVE], true)
            && ! hash_equals((string) $request->subject_version, $this->readiness->stateNow($period))) {
            return ['state_moved'];
        }

        return match (ClosingApproval::subjectOf($request)) {
            ClosingApproval::REOPEN => $period->isApproved() ? [] : ['no_longer_signed'],
            ClosingApproval::EXCEPTION => self::exception($request)?->ended_at === null ? [] : ['exception_over'],
            ClosingApproval::APPROVE => array_values(array_filter([
                in_array((string) $period->status, ClosingLifecycle::approvable(), true) ? null : 'not_in_review',
                ClosingApproval::standsFor($period, ClosingApproval::REVIEW, (string) $request->subject_version) ? null : 'review_not_standing',
            ])),
            default => [],
        };
    }

    public function mustStay(Approval $given): array
    {
        $period = $this->period($given);

        return $period === null ? ['unknown:closing_period'] : array_values(array_filter([
            self::whyItStays($given, $period, fn (): string => (string) $this->readiness->for($period)['source_fingerprint']),
        ]));
    }

    /**
     * Why this can no longer be taken back, or null where it can.
     *
     * @param  Closure(): string  $fingerprint  the state the period is in now, asked for only where it
     *                                          matters, because it is read from the books
     */
    public static function whyItStays(Approval $given, ClosingPeriod $period, Closure $fingerprint): ?string
    {
        $about = ClosingApproval::subjectOf($given);

        if ($about === ClosingApproval::EXCEPTION) {
            return self::exception($given)?->ended_at === null ? null : 'no_longer_stands';
        }

        if ($about === ClosingApproval::REOPEN) {
            return self::whole($given) ? 'already_reopened' : ($period->isApproved() ? null : 'no_longer_stands');
        }

        return match (true) {
            ! hash_equals((string) $given->subject_version, $fingerprint()) => 'no_longer_stands',
            // The review is what the signature rests on. The signature goes first.
            $about === ClosingApproval::REVIEW && $period->isApproved() => 'approval_rests_on_it',
            default => null,
        };
    }

    public function takenBack(Approval $given, User $by, string $reason): void
    {
        $period = $this->period($given);

        if ($period === null) {
            return;
        }

        $about = ClosingApproval::subjectOf($given);

        if ($about === ClosingApproval::EXCEPTION) {
            $this->exceptionTakenBack($given, $period, $by, $reason);

            return;
        }

        $signed = $period->isApproved();

        $version = $about === ClosingApproval::APPROVE && $signed
            ? $this->unsign($period, ClosingVersion::APPROVAL_TAKEN_BACK, $by, $reason)
            : null;

        // What rested on it waits for something that is gone. Where it was one name of two and nothing
        // rested on it yet, that is the request for the other name and nothing else.
        $everything = $about === ClosingApproval::REVIEW || ($about === ClosingApproval::APPROVE && $signed);
        $dropped = $this->reopening->dropWhatWaits($period, $by, 'closing_signature_taken_back', $everything
            ? null
            : static fn (Approval $one): bool => (int) ($one->payload['signs'] ?? 0) === (int) $given->id);

        $this->audit->log(match ($about) {
            ClosingApproval::REVIEW => self::REVIEW_TAKEN_BACK,
            ClosingApproval::REOPEN => ClosingReopening::REFUSED,
            default => self::APPROVAL_TAKEN_BACK,
        }, $period, [
            'approval_id' => (int) $given->id,
            'superseded_approvals' => $dropped,
            'period_status' => (string) $period->status,
            ...($version === null ? [] : ['version' => $version->number]),
        ], actor: $by, companyId: $period->book()->companyId);
    }

    /** @return list<string> */
    private function againstSigning(ClosingPeriod $period, Approval $request): array
    {
        $readiness = $this->readiness->for($period);
        $fingerprint = (string) $readiness['source_fingerprint'];

        if (! hash_equals((string) $request->subject_version, $fingerprint)) {
            // What the decider was shown is still what the request says. The period is not.
            return ['state_moved'];
        }

        if (ClosingApproval::subjectOf($request) !== ClosingApproval::APPROVE) {
            return [];
        }

        return array_values(array_filter([
            $readiness['holding_the_close'] === [] ? null : 'blocked',
            in_array((string) $period->status, ClosingLifecycle::approvable(), true) ? null : 'not_in_review',
            ClosingApproval::standsFor($period, ClosingApproval::REVIEW, $fingerprint) ? null : 'review_not_standing',
        ]));
    }

    /** @return list<string> */
    private function againstReopening(ClosingPeriod $period): array
    {
        return $period->isApproved() && $this->readiness->approvalStillStands($period) ? [] : ['no_longer_signed'];
    }

    /** @return list<string> */
    private function againstException(ClosingPeriod $period, Approval $request, User $by): array
    {
        $exception = self::exception($request);

        if ($exception === null || $exception->ended_at !== null) {
            return ['exception_over'];
        }

        if (! ClosingExceptions::mayRead((string) $exception->hold_reason, (string) $exception->hold_subject, $by)) {
            return ['cannot_read_what_is_missing'];
        }

        if ($exception->until->toDateString() < BookClock::today($period->book())->toDateString()) {
            return ['day_has_passed'];
        }

        // Done since, or no longer what it was when it was asked about.
        return in_array($exception->hold_digest, array_column($this->readiness->for($period)['holding_the_close'], 'digest'), true)
            ? []
            : ['hold_gone'];
    }

    /** The first yes of two. It asks for the other and changes nothing. */
    private function askForTheSecond(Approval $given, ClosingPeriod $period, User $by): void
    {
        [$second, $problems] = $this->approvals->request(
            operation: ClosingApproval::COUNTERSIGN,
            by: $by,
            payload: [
                ...$given->payload,
                'signs' => (int) $given->id,
                'signs_operation' => (string) $given->operation,
                'signed_first_at' => $given->decided_at?->toIso8601String(),
            ],
            companyId: $period->book()->companyId,
            legalEntityId: $period->book()->entityId,
            subjectType: (string) $given->subject_type,
            subjectId: (int) $given->subject_id,
            subjectVersion: (string) $given->subject_version,
            idempotencyKey: 'closing-countersign:'.$given->id,
        );

        if ($second === null) {
            // A first signature with no way to the second would be a decision nobody can finish.
            throw new LogicException('The second signature could not be asked for: '.implode(' ', $problems));
        }

        $this->audit->log(self::FIRST_SIGNATURE, $period, [
            'approval_id' => (int) $given->id,
            'about' => (string) $given->operation,
            'second_approval_id' => (int) $second->id,
        ], actor: $by, companyId: $period->book()->companyId);
    }

    private function reviewed(Approval $decided, ClosingPeriod $period, User $by): void
    {
        // A review leaves the period in review: the final approval is still to come. Anything sent
        // back goes to whoever is doing the work.
        if (! $decided->isApproved()) {
            $this->backToWork($period);
        }

        $this->note($decided->isApproved() ? self::REVIEW_RECORDED : self::REVIEW_REFUSED, $decided, $period, $by);
    }

    private function signed(Approval $decided, Approval $first, ClosingPeriod $period, User $by): void
    {
        if (! $decided->isApproved()) {
            $this->backToWork($period);
            $this->note(self::APPROVAL_REFUSED, $decided, $period, $by);

            return;
        }

        if (ClosingLifecycle::may((string) $period->status, ClosingLifecycle::APPROVED)) {
            $period->forceFill(['status' => ClosingLifecycle::APPROVED])->save();
        }

        $version = ClosingVersions::begin($period, $first, $first->is($decided) ? null : $decided);
        $this->dropExceptionsNobodyNeeds($period, $by);

        $this->note(self::APPROVED, $decided, $period, $by, ['version' => $version->number]);
    }

    /** The period is signed, so what somebody still asks to have accepted was done in the meantime. */
    private function dropExceptionsNobodyNeeds(ClosingPeriod $period, User $by): void
    {
        $asked = ClosingException::query()
            ->where('closing_period_id', '=', $period->id)
            ->whereNull('accepted_at')
            ->whereNull('ended_at')
            ->pluck('id');

        Approval::query()
            ->where('subject_type', '=', ClosingException::class)
            ->whereIn('subject_id', $asked)
            ->pending()
            ->pluck('id')
            ->each(fn (int $id): array => $this->approvals->supersede($id, $by, 'closing_period_approved'));
    }

    private function reopened(Approval $decided, Approval $first, ClosingPeriod $period, User $by): void
    {
        if ($decided->isApproved()) {
            $this->reopening->carryOut($period, $first, $by);

            return;
        }

        $this->audit->log(ClosingReopening::REFUSED, $period, [
            'approval_id' => (int) $decided->id,
            'period_status' => (string) $period->status,
        ], actor: $by, companyId: $period->book()->companyId);
    }

    private function accepted(Approval $decided, ClosingPeriod $period, User $by): void
    {
        $exception = self::exception($decided);

        if ($exception === null) {
            return;
        }

        $decided->isApproved()
            ? ClosingExceptions::accept($exception)
            : ClosingExceptions::end($exception, ClosingException::REFUSED, $by);

        $this->audit->log($decided->isApproved() ? self::EXCEPTION_ACCEPTED : self::EXCEPTION_REFUSED, $exception, [
            'closing_period_id' => (int) $period->id,
            'about' => (string) $exception->hold_reason,
            'subject' => (string) $exception->hold_subject,
            'until' => $exception->until->toDateString(),
            'approval_id' => (int) $decided->id,
        ], actor: $by, companyId: $period->book()->companyId);
    }

    /** What was accepted no longer is, and a period that was signed on the strength of it is not signed. */
    private function exceptionTakenBack(Approval $given, ClosingPeriod $period, User $by, string $reason): void
    {
        $exception = self::exception($given);

        if ($exception === null) {
            return;
        }

        $counted = $exception->isOnRecord();
        ClosingExceptions::end($exception, ClosingException::TAKEN_BACK, $by);

        // The other signature, where it is still waited for.
        $waiting = $given->operation === ClosingApproval::COUNTERSIGN ? null : ClosingApproval::secondOf($given);

        if ($waiting?->isPending() === true) {
            $this->approvals->supersede((int) $waiting->id, $by, 'closing_signature_taken_back');
        }

        $version = $counted && $period->isApproved()
            ? $this->unsign($period, ClosingVersion::EXCEPTION_ENDED, $by, $reason)
            : null;

        if ($version !== null) {
            $this->reopening->dropWhatWaits($period, $by, 'closing_signature_taken_back');
        }

        $this->audit->log(ClosingExceptions::ENDED, $exception, [
            'closing_period_id' => (int) $period->id,
            'because' => ClosingException::TAKEN_BACK,
            'approval_id' => (int) $given->id,
            'period_status' => (string) $period->status,
            ...($version === null ? [] : ['version' => $version->number]),
        ], actor: $by, companyId: $period->book()->companyId);
    }

    /** The period is no longer signed. What was signed stays on record with how it ended. */
    private function unsign(ClosingPeriod $period, string $because, User $by, string $reason): ?ClosingVersion
    {
        $period->forceFill(['status' => ClosingLifecycle::LAPSED_APPROVAL_RETURNS_TO])->save();

        return ClosingVersions::end($period, $because, $by, $reason);
    }

    private function backToWork(ClosingPeriod $period): void
    {
        if (ClosingLifecycle::may((string) $period->status, ClosingLifecycle::IN_PROGRESS)) {
            $period->forceFill(['status' => ClosingLifecycle::IN_PROGRESS])->save();
        }
    }

    /** @param  array<string, mixed>  $more */
    private function note(string $act, Approval $decided, ClosingPeriod $period, User $by, array $more = []): void
    {
        $this->audit->log($act, $period, [
            'approval_id' => (int) $decided->id,
            'source_fingerprint' => $decided->subject_version,
            'figures_digest' => $decided->payload['figures_digest'] ?? null,
            'period_status' => (string) $period->status,
            ...$more,
        ], actor: $by, companyId: $period->book()->companyId);
    }

    private function firstStands(Approval $second): bool
    {
        $first = ClosingApproval::firstOf($second);

        return $first !== null && $first->isApproved() && ! $first->wasTakenBack() && $this->approvals->stillGivenBy($first);
    }

    /** Whether this is one of the names on a decision that everybody it takes has given. */
    private static function whole(Approval $given): bool
    {
        $first = $given->operation === ClosingApproval::COUNTERSIGN ? ClosingApproval::firstOf($given) : $given;

        return $first !== null && ClosingApproval::isWhole($first, ClosingApproval::secondOf($first));
    }

    private static function exception(Approval $request): ?ClosingException
    {
        return $request->subject_type === ClosingException::class && $request->subject_id !== null
            ? ClosingException::query()->find($request->subject_id)
            : null;
    }

    private function period(Approval $request): ?ClosingPeriod
    {
        $id = match ($request->subject_type) {
            ClosingPeriod::class => $request->subject_id,
            ClosingException::class => self::exception($request)?->closing_period_id,
            default => null,
        };

        return $id === null ? null : app(LegalEntityContext::class)->once('closing period '.$id, static fn (): ?ClosingPeriod => ClosingPeriod::query()->find($id));
    }
}
