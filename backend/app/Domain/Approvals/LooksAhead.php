<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;

/**
 * A rule that can look up at once, for many requests of its kind, what it is asked about each of them afterwards.
 * Nothing is decided by it, and nothing is different where it was not called: each request is then looked up by itself.
 */
interface LooksAhead
{
    /** @param  iterable<Approval>  $requests */
    public function lookAhead(iterable $requests): void;
}
