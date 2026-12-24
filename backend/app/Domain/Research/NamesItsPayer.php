<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Models\User;

/**
 * An allowance of work that has a switch and a payer of its own. The research into the law is one: whether
 * it may cost anything is turned on there, by a person who answers for it.
 */
interface NamesItsPayer extends Allowance
{
    /** Who pays for a model that searches. Null leaves it to whoever turned that way of searching on. */
    public function payer(): ?User;

    /** Whether this way of searching can be paid for at all from here. */
    public function reaches(string $way): bool;
}
