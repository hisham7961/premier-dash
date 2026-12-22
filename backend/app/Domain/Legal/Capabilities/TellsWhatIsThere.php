<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

/**
 * Which of the things the centre stands on this installation has.
 *
 * Answered where the assistant, the Odoo accounts and the connections to authorities can be seen,
 * because the legal module may see none of them.
 */
interface TellsWhatIsThere
{
    /** Whether it is there now. Never asked about what is given each time anew. */
    public function has(string $prerequisite): bool;
}
