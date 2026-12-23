<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalGate;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;

/**
 * Opening a signed period again — V4 §12 R12.13.
 *
 * Asked for with a reason, and done when two approvers have agreed to it. The approvals that rested on
 * the period are **kept and marked**, never deleted: §12 says so in as many words, and a deleted
 * approval would erase the fact that somebody signed this close off before it was unpicked. What stops
 * them is the fingerprint, which `reopened_at` is part of, and the version they signed is closed beside
 * them with how it ended.
 */
final readonly class ClosingReopening
{
    public const ASKED = 'legal.closing_reopening_asked';

    public const REFUSED = 'legal.closing_reopening_refused';

    public function __construct(
        private CompanyContext $companies,
        private ApprovalGate $approvals,
        private ClosingReadiness $readiness,
        private AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Ask two approvers to let the period be worked on again.
     *
     * Asking changes nothing about the period. Whoever finds the mistake is often whoever prepared the
     * books, so a preparer may ask; neither of the two who agree is one.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function ask(ClosingPeriod $period, User $by, string $reason): array
    {
        $problems = [];

        if (! $this->companies->isGranted((int) $period->company_id)) {
            $problems[] = 'unknown:company';
        }

        if (! ClosingLifecycle::may((string) $period->status, ClosingLifecycle::REOPENED)) {
            $problems[] = 'cannot_move:'.$period->status.':'.ClosingLifecycle::REOPENED;
        }

        if (trim($reason) === '') {
            $problems[] = 'missing:reason';
        }

        if (! ClosingExceptions::mayAsk($by, (int) $period->company_id)) {
            $problems[] = 'not_permitted';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        // Books that moved have undone the approval already, and nobody has to agree to that.
        if (! $this->readiness->approvalStillStands($period)) {
            return [null, ['no_longer_signed']];
        }

        if ($this->isAskedFor($period)) {
            return [null, ['asked_already']];
        }

        $version = ClosingVersions::inForce($period);

        [$approval, $problems] = $this->approvals->request(
            operation: ClosingApproval::REOPEN,
            by: $by,
            payload: [
                'closing_period_id' => (int) $period->id,
                'company_id' => (int) $period->company_id,
                'scope' => (string) $period->scope,
                'label' => (string) $period->label,
                'period_start' => $period->period_start?->toDateString(),
                'period_end' => $period->period_end?->toDateString(),
                'version' => $version?->number,
                'approved_at' => $version?->approved_at?->toIso8601String(),
                'source_fingerprint' => $version?->source_fingerprint,
                'figures_digest' => $version?->figures_digest,
                'because' => trim($reason),
                'approvers' => ClosingApproval::approversFor(ClosingApproval::REOPEN, $period),
            ],
            companyId: (int) $period->company_id,
            subjectType: $period->approvalSubjectType(),
            subjectId: (int) $period->id,
            subjectVersion: $version?->source_fingerprint ?? (string) $period->source_fingerprint,
            idempotencyKey: 'closing-reopening:'.$period->id,
        );

        if ($approval === null) {
            return [null, $problems];
        }

        $this->audit->log(self::ASKED, $period, [
            'approval_id' => (int) $approval->id,
            'version' => $version?->number,
        ], actor: $by, companyId: (int) $period->company_id);

        return [$approval, []];
    }

    /**
     * Two approvers have agreed. The period is open again and its version is closed.
     *
     * @param  Approval  $request  what was asked for, with the reason and whoever gave it
     * @param  User  $by  whoever signed last
     */
    public function carryOut(ClosingPeriod $period, Approval $request, User $by): void
    {
        $reason = (string) ($request->payload['because'] ?? '');

        $period->forceFill([
            'status' => ClosingLifecycle::REOPENED,
            'reopened_by' => $request->requested_by,
            'reopened_at' => now(),
            'reopen_reason' => $reason,
        ])->save();

        $version = ClosingVersions::end($period, ClosingVersion::REOPENED, $by, $reason);

        $this->audit->log(ClosingWorkspace::REOPENED, $period, [
            'reason' => $reason,
            'asked_by' => (int) $request->requested_by,
            'approval_id' => (int) $request->id,
            'version' => $version?->number,
            'superseded_approvals' => $this->dropWhatWaits($period, $by, 'closing_period_reopened'),
        ], actor: $by, companyId: (int) $period->company_id);
    }

    /** Whether one is waiting for its first or for its second yes. */
    public function isAskedFor(ClosingPeriod $period): bool
    {
        return $this->waiting($period)->contains(static fn (Approval $one): bool => ClosingApproval::subjectOf($one) === ClosingApproval::REOPEN);
    }

    /**
     * End the requests about the period that nobody has answered. What they describe is gone, and one
     * left waiting could still be agreed to.
     *
     * @param  (Closure(Approval): bool)|null  $only  which of them, and all where it is left out
     * @return list<int> the ones that ended
     */
    public function dropWhatWaits(ClosingPeriod $period, User $by, string $because, ?Closure $only = null): array
    {
        return $this->waiting($period)->filter($only ?? static fn (): bool => true)->map(function (Approval $row) use ($by, $because): int {
            $this->approvals->supersede((int) $row->id, $by, $because);

            return (int) $row->id;
        })->values()->all();
    }

    /** @return Collection<int, Approval> */
    private function waiting(ClosingPeriod $period): Collection
    {
        return Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->pending()
            ->orderBy('id')
            ->get()
            ->toBase();
    }
}
