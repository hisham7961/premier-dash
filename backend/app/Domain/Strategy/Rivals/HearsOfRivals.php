<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Jobs\Strategy\LookAtRivals;
use App\Jobs\Strategy\TakeInAPublicPage;
use App\Models\LegalEntity;

/** A public page that says something else, or another profile of the company. */
final readonly class HearsOfRivals implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        match (true) {
            // What was concluded about one of two who are one is worked again for both.
            in_array($change->kind, [Change::PROFILE, Change::PARTY], true) => LookAtRivals::dispatch((int) $company->id),
            $change->kind === Change::PUBLIC && $change->recordId !== null && in_array($change->recordType, TakeInAPublicPage::KNOWS, true) => TakeInAPublicPage::dispatch((int) $company->id, (string) $change->recordType, $change->recordId),
            default => null,
        };
    }
}
