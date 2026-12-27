<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Connecting\ReadingMoved;
use App\Domain\Enterprise\Connecting\Views\ConnectedView;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\ServiceProvider;

/** The pages of the integration center: what is connected, and that it moved. */
final class CenterProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(ConnectedView::class, Areas::VIEWS);
        $this->app->tag(ReadingMoved::class, SaysWhatMoved::TAG);
    }
}
