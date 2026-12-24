<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Jobs\Strategy\ReviewPlans;
use App\Models\LegalEntity;

/** A new profile, a changed law, a changed budget or a corrected piece of evidence may be what a plan rests on. */
final readonly class HearsOfPlans implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        in_array($change->kind, [Change::PROFILE, Change::LAW, Change::BUDGET, Change::EVIDENCE], true) && ReviewPlans::dispatch((int) $company->id);
    }
}
