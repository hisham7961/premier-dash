<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\LegalEntity;
use App\Models\User;

/** The answer while no outlook of the budgets is worked out. */
final class NobodyPlansYet implements TellsTheOutlookOfBudgets
{
    public function needs(): array
    {
        return [];
    }

    public function plannedCosts(User $reader, LegalEntity $company, DateRange $days, string $currency): Metric
    {
        return Metric::missing(Unavailable::NOBODY_RECORDED_IT, (string) __('enterprise_whatif.ground.no_outlook', locale: 'en'), (string) __('enterprise_whatif.ground.no_outlook', locale: 'ar'));
    }
}
