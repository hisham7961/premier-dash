<?php

declare(strict_types=1);

namespace App\Providers\Access;

use App\Domain\Access\Reauthentication;
use App\Domain\Access\Recovery\Recoveries;
use App\Domain\Access\StrongReauthentication;
use App\Domain\Approvals\DecisionRule;
use App\Models\AccountRecovery;
use App\Models\Approval;
use App\Models\User;

/** What a yes or a no about a recovery has to meet, and what follows from it. */
final class RecoveryDecision implements DecisionRule
{
    public function __construct(private readonly Recoveries $recoveries) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $recovery = AccountRecovery::query()->find($request->subject_id);

        if ($recovery === null || $recovery->state !== AccountRecovery::WAITING || $recovery->stands_until->isPast()) {
            return ['not_waiting'];
        }

        return array_keys(array_filter([
            'yourself' => (int) $recovery->user_id === (int) $by->id,
            // The gate says so about a yes. Whoever opened it takes it back, and does not refuse it.
            'needs_a_second_person' => (int) $recovery->opened_by === (int) $by->id,
            // Agreeing lets somebody into an account just as opening does, so it takes as much.
            'confirm_again' => $decision === Approval::APPROVED && ! StrongReauthentication::isFresh(Reauthentication::tokenOf($by)),
        ]));
    }

    public function decided(Approval $decided, User $by): void
    {
        $recovery = AccountRecovery::query()->findOrFail($decided->subject_id);

        $decided->status === Approval::APPROVED
            ? $this->recoveries->approve($recovery, $by)
            : $this->recoveries->decline($recovery, $by);
    }
}
