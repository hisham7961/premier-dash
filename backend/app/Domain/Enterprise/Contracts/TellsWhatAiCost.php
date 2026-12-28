<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Domain\Analytics\Support\DateRange;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What the own platform's use of models cost, as its one ledger has it. The ledger is kept elsewhere and is only read
 * here: nothing of it is written down a second time.
 */
interface TellsWhatAiCost
{
    /** Whether a reader may see what the ledger holds. */
    public function isOpenTo(User $reader): bool;

    /** @return list<AiCost> of one company in some days, by month, provider, model and purpose */
    public function of(LegalEntity $company, DateRange $days): array;
}
