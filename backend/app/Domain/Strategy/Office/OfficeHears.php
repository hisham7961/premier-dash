<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Models\LegalEntity;

/** Whatever changed about a company, its tower is worked out again. */
final class OfficeHears implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        Tower::forget((int) $company->id);
    }
}
