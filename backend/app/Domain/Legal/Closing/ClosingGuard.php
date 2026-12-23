<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\CompanyContext;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Whether a period may be written to and by whom, and what a write does to its state.
 *
 * Shared by everything that records something against a close, so that no way in forgets that a
 * signed period is read-only, or that whoever reviews or approves a period does not work on it.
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
     * describes. Have it opened again first, which is an act with a reason. The exception is an
     * approval the books have already moved out from under. Nobody has to reopen what is no longer
     * signed.
     *
     * @param  User|null  $worker  whoever is about to do some of the work, and null for an act that is
     *                             none of it
     * @return list<string>
     */
    public function problemsWriting(ClosingPeriod $period, ?User $worker = null): array
    {
        if (! $period->book()->isHeld()) {
            return ['unknown:company'];
        }

        if ($period->isApproved() && $this->readiness->approvalStillStands($period)) {
            return ['period_is_approved'];
        }

        return array_values(array_filter([$worker === null ? null : ClosingDuties::whyNotPrepare($period, $worker)]));
    }

    /**
     * Put this person among those who prepared the period, and move it along with what they did.
     *
     * @return array<string, mixed> what to add to the act's audit entry
     */
    public function worked(ClosingPeriod $period, User $by, string $towards = ClosingLifecycle::IN_PROGRESS): array
    {
        $this->remember($period, $by);

        return $this->carry($period, $towards);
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
            $ended = ClosingVersions::end($period, ClosingVersion::FIGURES_MOVED);

            return [
                'period_status' => ClosingLifecycle::LAPSED_APPROVAL_RETURNS_TO,
                'approval_lapsed' => true,
                'ended_version' => $ended?->number,
            ];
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

    /**
     * Among those who prepared it from now on. Added where the list stands, so that two people who work
     * at the same moment are both on it.
     */
    public function remember(ClosingPeriod $period, User $by): void
    {
        $person = (int) $by->id;

        if (in_array($person, $period->preparers(), true)) {
            return;
        }

        DB::table('legal_closing_periods')
            ->where('company_id', $period->company_id)
            ->where('legal_entity_id', $period->legal_entity_id)
            ->where('id', $period->id)
            ->whereRaw('not prepared_by @> to_jsonb(?::bigint)', [$person])
            ->update(['prepared_by' => DB::raw("prepared_by || to_jsonb({$person}::bigint)")]);

        // As it is in the table now, so that saving the row for another reason does not write a list back.
        $period->forceFill(['prepared_by' => [...$period->preparers(), $person]])->syncOriginalAttribute('prepared_by');
    }
}
