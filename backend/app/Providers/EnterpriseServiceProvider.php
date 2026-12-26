<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Notifications\AnyOfTheCenters;
use Illuminate\Support\ServiceProvider;

/**
 * The connectivity and operational intelligence center, put together from its pieces.
 *
 * Every class `App\Providers\Enterprise\<Piece>Provider` is found and registered by its place, in the order of their
 * names, so a new piece changes no list. None may rest on the order.
 */
final class EnterpriseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(EnterpriseScope::class);
        $this->app->bind(SaysWhetherToRead::class, EnterpriseSwitch::class);
        $this->app->tag(EnterpriseSwitch::class, AnyOfTheCenters::TAG);

        foreach (glob(__DIR__.'/Enterprise/*Provider.php') ?: [] as $file) {
            $this->app->register(__NAMESPACE__.'\\Enterprise\\'.basename($file, '.php'));
        }
    }
}
