<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;
use App\Models\User;

/** A piece in which something waits for a decision. Tagged with the name of this interface. */
interface SaysWhatWaits
{
    /** @return list<Waiting> */
    public function waiting(LegalEntity $company, User $reader): array;
}
