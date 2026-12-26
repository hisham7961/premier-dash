<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Things\ThingsMoved;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Fabric\Identity\LinksForget;
use App\Domain\Fabric\Identity\RestsOnAThing;
use App\Domain\Fabric\Identity\WhatItTouches;
use Illuminate\Support\ServiceProvider;

/** Which things are one: who forgets, who says that it moved, and who is asked what rests on it. */
final class LinksProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(LinksForget::class, 'fabric.forgets');
        $this->app->tag(ThingsMoved::class, SaysWhatMoved::TAG);
        $this->app->when(WhatItTouches::class)->needs('$others')->giveTagged(RestsOnAThing::TAG);
    }
}
