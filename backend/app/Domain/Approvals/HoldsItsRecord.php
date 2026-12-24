<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;
use App\Models\User;

/**
 * A rule whose record two acts can reach at the same moment.
 *
 * Two requests about one record meet on nothing they both hold: each locks its own row. So the gate has the
 * module take the record first, then takes the request, and asks once more what can have changed since it
 * looked. The record before the request is the order everywhere, for a module that changes its record and
 * closes what was being asked about it too.
 */
interface HoldsItsRecord
{
    /** Hold the record until the transaction is over. The first thing in it. */
    public function hold(Approval $request): void;

    /**
     * What stands against it now that the record is held, or nothing. What costs a reading of the books is
     * asked before, in `objections()` and `mustStay()`, and not again here.
     *
     * @param  string  $act  one of `Approval::DECIDED`, or `ApprovalEvent::TAKEN_BACK`
     * @return list<string>
     */
    public function changedSince(Approval $request, User $by, string $act): array;
}
