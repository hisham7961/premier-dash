<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\KnowsTheNumbers;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\SaysWhetherItMayCost;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Reading\NumbersOfParcels;
use App\Domain\Connect\Reading\Reader;
use App\Domain\Connect\Way\Gate;
use App\Domain\Connect\Way\NobodySaysSo;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * How a source is reached and read: one gate, one reader, and the places manifests come from. A piece that has
 * manifests of its own tags them with `Manifests::TAG`.
 */
final class WireProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AsksAProvider::class, Gate::class);
        $this->app->bind(ReadsASource::class, Reader::class);
        $this->app->bind(KnowsTheNumbers::class, NumbersOfParcels::class);
        // Whoever answers these puts themselves in this place. Until then nothing is asked and nothing is spent.
        $this->app->bindIf(SaysWhetherToRead::class, NobodySaysSo::class);
        $this->app->bindIf(SaysWhetherItMayCost::class, NobodySaysSo::class);

        $this->app->bind(ShippedManifests::class, static fn (): ShippedManifests => new ShippedManifests(resource_path('connect')));
        $this->app->tag(ShippedManifests::class, Manifests::TAG);
        $this->app->scoped(Manifests::class, static fn (Application $app): Manifests => new Manifests($app->tagged(Manifests::TAG)));
    }
}
