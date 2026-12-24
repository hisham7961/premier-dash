<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;

/** A piece whose conclusions may have to be looked at again. Tagged with the name of this interface. */
interface HearsOfAChange
{
    /** Puts its own work into the queue and does nothing else: whoever tells of a change is waiting. It is called as nobody, inside the company. */
    public function changed(LegalEntity $company, Change $change): void;
}
