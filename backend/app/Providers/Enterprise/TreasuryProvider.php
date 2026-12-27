<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Treasury\Views\PayoutsView;
use App\Domain\Enterprise\Treasury\Views\PositionView;
use Illuminate\Support\ServiceProvider;

/** Money that is there, on its way, held back and owed: the views of the treasury and who is told of what people said. */
final class TreasuryProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([PositionView::class, PayoutsView::class], Areas::VIEWS);
    }
}
