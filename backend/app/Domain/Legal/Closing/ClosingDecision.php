<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\User;

/**
 * What deciding a review or a final approval means for a close.
 *
 * Registered with the shared gate, so a decision taken on the approvals page and one taken on the
 * period's own page are checked the same way and leave the same record.
 */
final class ClosingDecision implements DecisionRule
{
    public const REVIEW_RECORDED = 'legal.closing_review_recorded';

    public const REVIEW_REFUSED = 'legal.closing_review_refused';

    public const APPROVED = 'legal.closing_approved';

    public const APPROVAL_REFUSED = 'legal.closing_approval_refused';

    public function __construct(
        private readonly ClosingReadiness $readiness,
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
            && ClosingReviewers::canReview($by, (int) $period->company_id);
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

        $readiness = $this->readiness->for($period);

        if (! hash_equals((string) $request->subject_version, (string) $readiness['source_fingerprint'])) {
            // What the decider was shown is still what the request says. The period is not.
            return ['state_moved'];
        }

        if ($request->operation !== ClosingApproval::APPROVE) {
            return [];
        }

        $problems = [];

        if ($readiness['holding_the_close'] !== []) {
            $problems[] = 'blocked';
        }

        if (! in_array((string) $period->status, ClosingLifecycle::approvable(), true)) {
            $problems[] = 'not_in_review';
        }

        if (! ClosingApproval::standsFor($period, ClosingApproval::REVIEW, (string) $readiness['source_fingerprint'])) {
            $problems[] = 'review_not_standing';
        }

        return $problems;
    }

    public function decided(Approval $decided, User $by): void
    {
        $period = $this->period($decided);

        if ($period === null) {
            return;
        }

        $approved = $decided->isApproved();
        $final = $decided->operation === ClosingApproval::APPROVE;
        $was = (string) $period->status;

        // A review leaves the period in review: the final approval is still to come. Anything sent
        // back goes to whoever is doing the work.
        $becomes = match (true) {
            ! $approved => ClosingLifecycle::IN_PROGRESS,
            $final => ClosingLifecycle::APPROVED,
            default => $was,
        };

        if ($becomes !== $was && ClosingLifecycle::may($was, $becomes)) {
            $period->forceFill(['status' => $becomes])->save();
        }

        $this->audit->log(match (true) {
            $final => $approved ? self::APPROVED : self::APPROVAL_REFUSED,
            default => $approved ? self::REVIEW_RECORDED : self::REVIEW_REFUSED,
        }, $period, [
            'approval_id' => (int) $decided->id,
            'source_fingerprint' => $decided->subject_version,
            'figures_digest' => $decided->payload['figures_digest'] ?? null,
            'period_status' => (string) $period->status,
        ], actor: $by, companyId: (int) $period->company_id);
    }

    private function period(Approval $request): ?ClosingPeriod
    {
        return $request->subject_type === ClosingPeriod::class && $request->subject_id !== null
            ? ClosingPeriod::query()->find($request->subject_id)
            : null;
    }
}
