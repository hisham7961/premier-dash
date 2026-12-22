<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\CompanyContext;
use App\Models\ClosingPeriod;

/**
 * Whether a period may be written to, and what a write does to its state.
 *
 * Shared by everything that records something against a close, so that no way in forgets that a
 * signed period is read-only.
 */
final readonly class ClosingGuard
{
    public function __construct(
        private CompanyContext $companies,
        private ClosingReadiness $readiness,
    ) {}

    /**
     * The problems common to every write against a period.
     *
     * An approved period is read-only: work recorded against it would change the thing the approval
     * describes. Reopen it first, which is an act with a reason. The exception is an approval the
     * books have already moved out from under. Nobody has to reopen what is no longer signed.
     *
     * @return list<string>
     */
    public function problemsWriting(ClosingPeriod $period): array
    {
        if (! $this->companies->isGranted((int) $period->company_id)) {
            return ['unknown:company'];
        }

        return $period->isApproved() && $this->readiness->approvalStillStands($period)
            ? ['period_is_approved']
            : [];
    }

    /**
     * Move the period along with an act that has just been recorded against it.
     *
     * Not a transition a caller asks for: `in_progress` means somebody has started, and the only
     * honest moment to record that is when they do. It is part of the act, so it goes into that
     * act's audit entry and gets none of its own.
     *
     * @param  string  $towards  `in_progress` for work, `in_review` for a request to review
     * @return array<string, mixed> what to add to the act's audit entry
     */
    public function carry(ClosingPeriod $period, string $towards = ClosingLifecycle::IN_PROGRESS): array
    {
        $was = (string) $period->status;

        if ($period->isApproved()) {
            $period->forceFill(['status' => ClosingLifecycle::LAPSED_APPROVAL_RETURNS_TO])->save();

            return ['period_status' => ClosingLifecycle::LAPSED_APPROVAL_RETURNS_TO, 'approval_lapsed' => true];
        }

        $from = $towards === ClosingLifecycle::IN_PROGRESS
            ? [ClosingLifecycle::OPEN]
            : [ClosingLifecycle::OPEN, ClosingLifecycle::IN_PROGRESS, ClosingLifecycle::REOPENED];

        if (! in_array($was, $from, true) || ! ClosingLifecycle::may($was, $towards)) {
            return [];
        }

        $period->forceFill(['status' => $towards])->save();

        return ['period_status' => $towards];
    }
}
