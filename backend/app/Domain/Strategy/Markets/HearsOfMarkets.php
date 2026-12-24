<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Jobs\Strategy\LookAtMarkets;
use App\Models\LegalEntity;

/** Another profile of the company is another set of markets, and two parties that are one are one possible partner. */
final readonly class HearsOfMarkets implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        if ($change->kind === Change::PROFILE) {
            LookAtMarkets::dispatch((int) $company->id);
        }
    }
}
