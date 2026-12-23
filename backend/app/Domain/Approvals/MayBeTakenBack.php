<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;
use App\Models\User;

/**
 * A rule whose approvals hold only for as long as whoever gave them stands behind them.
 *
 * Most approvals are of something that is done once and cannot be undone by regretting it. Where one
 * is a state that lasts, like a signed period, it can be taken back: at once, with a reason, by
 * whoever gave it or by an owner. The approval stays on record as it was given, with what followed
 * beside it.
 */
interface MayBeTakenBack
{
    /**
     * Why this one can no longer be taken back, or nothing.
     *
     * @return list<string>
     */
    public function mustStay(Approval $given): array;

    /** What follows from it. Runs in the same transaction: both are written, or neither. */
    public function takenBack(Approval $given, User $by, string $reason): void;
}
