<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Jobs\Strategy\JoinPartners;
use App\Jobs\Strategy\LookAtMarkets;
use App\Models\LegalEntity;

/** Another profile of the company is another set of markets, and two parties that are one are one possible partner. */
final readonly class HearsOfMarkets implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        match ($change->kind) {
            Change::PROFILE => LookAtMarkets::dispatch((int) $company->id),
            Change::PARTY => JoinPartners::dispatch((int) $company->id, (int) $change->recordId),
            default => null,
        };
    }
}
