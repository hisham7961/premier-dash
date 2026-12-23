<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Models\ClosingPeriod;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\Request;
use LogicException;

/**
 * What somebody is trying to do, read off the request before the controller sees it.
 *
 * Null means a guardrail has nothing to say here: the request is for something this person may not
 * have, or does not exist, or is not the step a policy is about. The controller then gives the
 * answer it always gave. A guardrail that answered first would tell somebody with no right to a
 * report that a policy covers it.
 */
final class GuardedRequest
{
    public function __construct(
        private readonly GuardedExport $exports,
        private readonly GuardedGrant $grants,
    ) {}

    /** @param  string|null  $subject  what the route itself is about, where the request does not say */
    public function attempt(string $operation, Request $request, ?string $subject): ?GuardrailAttempt
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        return match ($operation) {
            GuardedOperation::EXPORT => $this->exports->attempt($request, $user, (string) $subject),
            GuardedOperation::APPROVAL => $this->grants->attempt($request, $user, $subject),
            GuardedOperation::DRAFT => $this->correspondence($request, $user),
            GuardedOperation::CLOSING => $this->closing($request, $user),
            GuardedOperation::REOPENING => $this->reopening($request, $user),
            // A route that names an operation nobody taught this class to read would be a guard that
            // guards nothing. It fails on the first request, and `GuardrailBoundaryTest` before that.
            default => throw new LogicException('No request is read for the guarded operation '.$operation),
        };
    }

    /** A letter marked as the one that may go out. Every other step it takes is only a record of what happened. */
    private function correspondence(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        $letter = $request->route('correspondence');

        if (! $entity instanceof LegalEntity
            || ! $letter instanceof LegalCorrespondence
            || (int) $letter->legal_entity_id !== (int) $entity->id
            || (string) $request->string('to') !== CorrespondenceVocabulary::APPROVED) {
            return null;
        }

        return new GuardrailAttempt(
            operation: GuardedOperation::DRAFT,
            actor: $user,
            companyIds: [],
            legalEntityIds: [(int) $entity->id],
            subjectKey: 'draft:correspondence:'.$letter->id,
            request: ['to' => CorrespondenceVocabulary::APPROVED, 'approval_id' => $request->integer('approval_id') ?: null],
            summary: ['draft' => 'correspondence:'.$letter->id, 'state' => CorrespondenceVocabulary::APPROVED],
        );
    }

    /** Only a step towards the close. Taking a period back a step puts nothing behind anybody. */
    private function closing(Request $request, User $user): ?GuardrailAttempt
    {
        $period = $request->route('period');
        $to = (string) $request->string('status');

        if (! $period instanceof ClosingPeriod
            || ! ClosingLifecycle::may((string) $period->status, $to)
            || ! in_array($to, [ClosingLifecycle::IN_REVIEW, ClosingLifecycle::APPROVED], true)) {
            return null;
        }

        return new GuardrailAttempt(
            operation: GuardedOperation::CLOSING,
            actor: $user,
            companyIds: $period->book()->companyIds(),
            legalEntityIds: $period->book()->entityIds(),
            subjectKey: 'closing_period:'.$period->id.':'.$to,
            request: ['from' => (string) $period->status, 'to' => $to],
            summary: ['closing_period' => (string) $period->label, 'state' => $to],
        );
    }

    private function reopening(Request $request, User $user): ?GuardrailAttempt
    {
        $period = $request->route('period');

        if (! $period instanceof ClosingPeriod || (string) $period->status !== ClosingLifecycle::APPROVED) {
            return null;
        }

        return new GuardrailAttempt(
            operation: GuardedOperation::REOPENING,
            actor: $user,
            companyIds: $period->book()->companyIds(),
            legalEntityIds: $period->book()->entityIds(),
            subjectKey: 'closing_period:'.$period->id.':'.ClosingLifecycle::REOPENED,
            // The reason is part of what somebody releases. It is digested here and never copied.
            request: ['reason' => (string) $request->string('reason')],
            summary: ['closing_period' => (string) $period->label],
        );
    }
}
