<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * The office as somebody may see it, worked out from the records at that moment, in the shape of §10 of the
 * architecture. Answered by `office`; until then it is an office with nobody drawn in it and says so under `why`.
 */
interface Projection
{
    /** @return array<string, mixed> `seq, as_of, poll_after, office, layout, figures, gatherings, counts` */
    public function now(WorkforceOffice $office, User $reader): array;

    /** @return array<string, mixed> `seq, resync, poll_after, events, figures, gone, gatherings, counts` */
    public function after(WorkforceOffice $office, User $reader, int $seq): array;
}
