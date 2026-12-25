<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Ledger;
use App\Domain\Workforce\Contracts\PurseOfARun;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Contracts\SaysWhatIsLeft;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Costs\Bill;
use App\Models\WorkforceOffice;

/** While nobody keeps the money of the workforce, there is none to spend and nothing is known of what was spent. */
final readonly class NoMoney implements Ledger, Purses, PursesOfRuns, SaysWhatIsLeft
{
    public function hasRoomFor(ActingFor $acting, Amounts $estimate): bool
    {
        return $estimate->isFree();
    }

    public function open(ActingFor $acting, Amounts $estimate): PurseOfARun
    {
        return new EmptyPurse;
    }

    public function ofRun(int $run, ActingFor $acting, Amounts $estimate): PurseOfARun
    {
        return new EmptyPurse;
    }

    public function of(WorkforceOffice $office, string $what, int $id): Bill
    {
        return new Bill(unknown: 'costs_are_not_told');
    }
}
