<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;
use App\Models\User;

/** A piece whose records can be searched for. Tagged with the name of this interface. */
interface IsFoundBySearch
{
    /** @return list<Found> the best first, and only what the reader may open */
    public function find(LegalEntity $company, User $reader, string $words, int $limit): array;
}
