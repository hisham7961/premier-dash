<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\WhatIf\NobodyPlansYet;
use App\Domain\Enterprise\WhatIf\TellsTheOutlookOfBudgets;
use Illuminate\Support\ServiceProvider;

/** What another decision would bring, and what may come. */
final class WhatifProvider extends ServiceProvider
{
    public function register(): void
    {
        // Whoever works out the outlook of the budgets binds its own answer, before or after this one.
        $this->app->bindIf(TellsTheOutlookOfBudgets::class, NobodyPlansYet::class);
    }
}
