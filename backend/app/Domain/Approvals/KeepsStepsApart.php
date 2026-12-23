<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;
use App\Models\User;

/**
 * A rule whose request is one step of several, each of which is somebody else's.
 *
 * {@see NamesWhoPrepared} keeps whoever did the work from deciding it. Where a decision follows on
 * another decision, the person who gave that one is kept from this one as well, and is told which it
 * was. No permission and no ownership lifts it.
 */
interface KeepsStepsApart
{
    /** The sentence that says which other step was theirs, by its key, or null where none was. */
    public function tookAnother(Approval $request, User $by): ?string;

    /**
     * Everybody who took one of those other steps.
     *
     * Somebody who can sign in as the person answering is kept out by their own step as well.
     *
     * @return list<int> their user ids
     */
    public function whoTookAnother(Approval $request): array;
}
