<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;
use App\Models\User;

/** A piece in which something waits for a decision. Tagged with the name of this interface. */
interface SaysWhatWaits
{
    /** @return list<Waiting> the most pressing first; a piece that does not tell of all says so with {@see Waiting::atMost} */
    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array;
}
