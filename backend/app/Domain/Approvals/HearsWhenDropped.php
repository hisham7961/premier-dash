<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;
use App\Models\User;

/**
 * A rule that keeps a record of its own beside a request, and has to know when the request ends with
 * nobody having answered it: taken back by whoever asked, or replaced.
 */
interface HearsWhenDropped
{
    /**
     * Runs in the same transaction as the request's own ending.
     *
     * @param  User|null  $by  nobody, where the work of the platform itself replaced it
     */
    public function dropped(Approval $request, ?User $by): void;
}
