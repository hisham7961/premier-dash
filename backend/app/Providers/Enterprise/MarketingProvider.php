<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Marketing\Views\BudgetView;
use App\Domain\Enterprise\Marketing\Views\CampaignsView;
use App\Domain\Enterprise\Marketing\Views\ClaimsView;
use App\Domain\Enterprise\Marketing\Views\CreativesView;
use App\Domain\Enterprise\Marketing\Views\CustomersView;
use App\Domain\Enterprise\Marketing\Views\ExperimentsView;
use App\Domain\Enterprise\Marketing\Views\FunnelView;
use App\Domain\Enterprise\Marketing\Views\Overview;
use App\Domain\Enterprise\Marketing\Views\SeasonsView;
use App\Domain\Enterprise\Marketing\WrittenHereMoved;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\ServiceProvider;

/** What advertising brings, and what nobody can know of it. */
final class MarketingProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([Overview::class, CampaignsView::class, BudgetView::class, ClaimsView::class, CreativesView::class, FunnelView::class, CustomersView::class, SeasonsView::class, ExperimentsView::class], Areas::VIEWS);
        $this->app->tag([WrittenHereMoved::class], SaysWhatMoved::TAG);
    }
}
