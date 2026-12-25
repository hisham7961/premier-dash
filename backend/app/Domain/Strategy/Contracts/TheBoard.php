<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/** How a part of the center brings a question to the people who decide. */
interface TheBoard
{
    /** @return int the decision, the one that is open about it already where there is one */
    public function propose(Knowledge $who, Proposal $proposal, ?User $by = null): int;

    /** Whoever brought a question does not ask it any more. What was decided stays decided. */
    public function takeBack(int $decision, ?User $by = null): void;
}
