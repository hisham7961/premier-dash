<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Treasury\Views\AheadView;
use App\Domain\Enterprise\Treasury\Views\CodView;
use App\Domain\Enterprise\Treasury\Views\CurrenciesView;
use App\Domain\Enterprise\Treasury\Views\FeesView;
use App\Domain\Enterprise\Treasury\Views\GatewaysView;
use App\Domain\Enterprise\Treasury\Views\MovementsView;
use App\Domain\Enterprise\Treasury\Views\PayoutsView;
use App\Domain\Enterprise\Treasury\Views\PositionView;
use App\Domain\Enterprise\Treasury\Views\RefundsView;
use App\Domain\Enterprise\Treasury\Views\WorkingCapitalView;
use App\Domain\Intelligence\CashFlow\ToldMoneySource;
use App\Providers\Enterprise\Treasury\ToldToTheForecast;
use Illuminate\Support\ServiceProvider;

/** Money that is there, on its way, held back and owed: the views of the treasury and who is told of what people said. */
final class TreasuryProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ToldMoneySource::class, ToldToTheForecast::class);
        $this->app->tag([
            PositionView::class, PayoutsView::class, MovementsView::class, GatewaysView::class, CodView::class,
            RefundsView::class, FeesView::class, CurrenciesView::class, WorkingCapitalView::class, AheadView::class,
        ], Areas::VIEWS);
    }
}
