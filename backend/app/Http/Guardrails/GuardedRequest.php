<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\Approval;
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
        private readonly CompanyContext $companies,
        private readonly ApprovalGate $approvals,
    ) {}

    /** @param  string|null  $subject  what the route itself is about, where the request does not say */
    public function attempt(string $operation, Request $request, ?string $subject): ?GuardrailAttempt
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        return match ($operation) {
            GuardedOperation::EXPORT => $this->export($request, $user, (string) $subject),
            GuardedOperation::APPROVAL => $this->approval($request, $user),
            GuardedOperation::DRAFT => $this->correspondence($request, $user),
            GuardedOperation::CLOSING => $this->closing($request, $user),
            GuardedOperation::REOPENING => $this->reopening($request, $user),
            // A route that names an operation nobody taught this class to read would be a guard that
            // guards nothing. It fails on the first request, and `GuardrailBoundaryTest` before that.
            default => throw new LogicException('No request is read for the guarded operation '.$operation),
        };
    }

    private function export(Request $request, User $user, string $subject): ?GuardrailAttempt
    {
        $report = $subject === 'report' ? (string) $request->string('report') : $subject;
        $format = (string) $request->string('format', 'csv');

        if ($this->companies->isEmpty() || ! in_array($format, ReportDefinition::FORMATS, true)) {
            return null;
        }

        if ($subject === 'report'
            && (! in_array($report, ReportCatalogue::ids(), true) || ! ReportCatalogue::get($report)->permits($user))) {
            return null;
        }

        [$from, $to] = self::days($request);

        return new GuardrailAttempt(
            operation: GuardedOperation::EXPORT,
            actor: $user,
            companyIds: $this->companies->ids(),
            legalEntityIds: [],
            subjectKey: 'report:'.$report,
            // The days as well as the name of the period. "This month" released on the last day of
            // one is not the next one.
            request: ['asked' => $request->except(['mode', 'locale', 'companies', 'entities']), 'from' => $from, 'to' => $to],
            summary: ['report' => $report, 'format' => $format, 'from' => $from, 'to' => $to],
        );
    }

    private function approval(Request $request, User $user): ?GuardrailAttempt
    {
        $approval = $request->route('approval');

        if (! $approval instanceof Approval
            || $approval->status !== Approval::PENDING
            || ! GuardrailGate::coversApproval($approval)
            || ! $this->approvals->mayDecide($user, (string) $approval->operation)
            || (ApprovalOperation::needsASecondPerson((string) $approval->operation) && (int) $approval->requested_by === (int) $user->id)) {
            return null;
        }

        return new GuardrailAttempt(
            operation: GuardedOperation::APPROVAL,
            actor: $user,
            companyIds: $approval->company_id === null ? [] : [(int) $approval->company_id],
            legalEntityIds: $approval->legal_entity_id === null ? [] : [(int) $approval->legal_entity_id],
            subjectKey: 'approval:'.$approval->id,
            request: ['digest' => $approval->payload_digest],
            summary: ['approval' => (int) $approval->id, 'approved_operation' => (string) $approval->operation],
        );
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
            companyIds: [(int) $period->company_id],
            legalEntityIds: [],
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
            companyIds: [(int) $period->company_id],
            legalEntityIds: [],
            subjectKey: 'closing_period:'.$period->id.':'.ClosingLifecycle::REOPENED,
            // The reason is part of what somebody releases. It is digested here and never copied.
            request: ['reason' => (string) $request->string('reason')],
            summary: ['closing_period' => (string) $period->label],
        );
    }

    /**
     * The first and last day a request covers, where it says so in a way anybody can read.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function days(Request $request): array
    {
        $preset = (string) $request->string('range');

        if (in_array($preset, DateRange::presets(), true)) {
            $range = DateRange::preset($preset);

            return [$range->start->toDateString(), $range->end->toDateString()];
        }

        $day = static function (string $key) use ($request): ?string {
            $given = $request->input($key);

            // Read before anything is validated, and shown to whoever releases it: a date or nothing.
            return is_string($given) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $given) === 1 ? $given : null;
        };

        return [$day('from'), $day('to')];
    }
}
