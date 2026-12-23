<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;

/**
 * A rule that can say who did the work a request is about.
 *
 * The second person is measured against whoever asked, and somebody can ask for another. Where it
 * matters who prepared the thing itself, the module that keeps it says so here, and the gate turns
 * down a yes from any of them. No permission and no ownership lifts it.
 */
interface NamesWhoPrepared
{
    /** @return list<int> their user ids, or none where nobody is on record */
    public function preparers(Approval $request): array;
}
