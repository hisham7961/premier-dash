<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;

/**
 * Whoever keeps the doors of the offices says here which of them are open to somebody. An entry of the audit trail
 * that names an office is read by those alone, by the same rule as the office itself.
 */
interface OfficeDoors
{
    /** @return list<int> also those that rest at the moment */
    public function openTo(User $reader): array;
}
