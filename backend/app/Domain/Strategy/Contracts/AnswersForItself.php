<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;
use App\Models\User;

/** A piece that keeps what it foretold or raised beside what became of it. Tagged with the name of this interface. */
interface AnswersForItself
{
    /** @return list<Account> only over what this reader may see */
    public function accounts(LegalEntity $company, User $reader): array;
}
