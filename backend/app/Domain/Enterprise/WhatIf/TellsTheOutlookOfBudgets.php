<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What the rolling outlook of the budgets says a company will spend beside its goods, its bills and its advertising.
 *
 * The planning of budgets answers this once it is there. Until then nobody knows it, which is never the same as nothing.
 */
interface TellsTheOutlookOfBudgets
{
    /** What is planned to be spent in these days in this currency, or why that cannot be said to this reader. */
    public function plannedCosts(User $reader, LegalEntity $company, DateRange $days, string $currency): Metric;
}
