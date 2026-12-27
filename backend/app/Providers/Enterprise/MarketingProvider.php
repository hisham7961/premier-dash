<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Marketing\Views\BudgetView;
use App\Domain\Enterprise\Marketing\Views\CampaignsView;
use App\Domain\Enterprise\Marketing\Views\ClaimsView;
use App\Domain\Enterprise\Marketing\Views\CreativesView;
use App\Domain\Enterprise\Marketing\Views\Overview;
use Illuminate\Support\ServiceProvider;

/** What advertising brings, and what nobody can know of it. */
final class MarketingProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([Overview::class, CampaignsView::class, BudgetView::class, ClaimsView::class, CreativesView::class], Areas::VIEWS);
    }
}
