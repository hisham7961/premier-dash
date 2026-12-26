<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Things\PaymentsToChoose;
use App\Domain\Enterprise\Things\ThingsMoved;
use App\Domain\Enterprise\Things\ThingsToChoose;
use App\Domain\Enterprise\Things\Views\Customer360;
use App\Domain\Enterprise\Things\Views\Order360;
use App\Domain\Enterprise\Things\Views\Payment360;
use App\Domain\Enterprise\Things\Views\Product360;
use App\Domain\Enterprise\Views\Asked\OffersAChoice;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Fabric\Identity\LinksForget;
use App\Domain\Fabric\Identity\RestsOnAThing;
use App\Domain\Fabric\Identity\WhatItTouches;
use Illuminate\Support\ServiceProvider;

/** Which things are one, the views round one of them, who forgets, and who is asked what rests on it. */
final class LinksProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(LinksForget::class, 'fabric.forgets');
        $this->app->tag(ThingsMoved::class, SaysWhatMoved::TAG);
        $this->app->tag([Product360::class, Customer360::class, Order360::class, Payment360::class], Areas::VIEWS);
        $this->app->tag(PaymentsToChoose::class, OffersAChoice::TAG);

        foreach (array_keys(ThingsToChoose::FILTERS) as $filter) {
            $this->app->bind('enterprise.filter.'.$filter, static fn (): ThingsToChoose => new ThingsToChoose($filter));
            $this->app->tag('enterprise.filter.'.$filter, OffersAChoice::TAG);
        }

        $this->app->when(WhatItTouches::class)->needs('$others')->giveTagged(RestsOnAThing::TAG);
    }
}
