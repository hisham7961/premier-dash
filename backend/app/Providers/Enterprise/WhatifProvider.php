<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\WhatIf\Coming\WhatCame;
use App\Domain\Enterprise\WhatIf\NobodyPlansYet;
use App\Domain\Enterprise\WhatIf\TellsTheOutlookOfBudgets;
use App\Domain\Enterprise\WhatIf\Views;
use App\Domain\Strategy\Contracts\CountsWhatCame;
use Illuminate\Support\ServiceProvider;

/** What another decision would bring, and what may come. */
final class WhatifProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([Views\MarketingAhead::class, Views\ScalingView::class, Views\CommerceAhead::class, Views\SupplyAhead::class, Views\TechnologyAhead::class, Views\ExcellenceAhead::class, Views\TowerAhead::class], Areas::VIEWS);
        $this->app->bind(CountsWhatCame::class, WhatCame::class);
        // Whoever works out the outlook of the budgets binds its own answer, before or after this one.
        $this->app->bindIf(TellsTheOutlookOfBudgets::class, NobodyPlansYet::class);
    }
}
