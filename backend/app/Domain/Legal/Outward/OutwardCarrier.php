<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Models\User;

/**
 * A way to do one kind of thing outside. None is shipped but the one for filings, and that one has no
 * connection to any authority behind it.
 */
interface OutwardCarrier
{
    /**
     * Everything that keeps this act from going to its destination now.
     *
     * Asked on every attempt and never remembered, so that a destination somebody closes a moment ago
     * is closed for the very next one.
     *
     * @return list<string>
     */
    public function unmet(OutwardAct $act, User $by): array;

    /**
     * Do it, once.
     *
     * Throws where no answer came, because then nobody knows whether it happened. An answer says that
     * it was taken, and never that it was accepted.
     *
     * @return array{reference: ?string, acknowledgement: array<string, mixed>}
     */
    public function carry(OutwardAct $act): array;
}
