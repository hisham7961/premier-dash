<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Supply\Views\Landed;
use App\Domain\Enterprise\Supply\Views\LotsAndDays;
use App\Domain\Enterprise\Supply\Views\WayOfGoods;
use Illuminate\Support\ServiceProvider;

/** Suppliers, goods on their way, stores, lots, parcels and returns. */
final class SupplyProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([WayOfGoods::class, Landed::class, LotsAndDays::class], Areas::VIEWS);
    }
}
