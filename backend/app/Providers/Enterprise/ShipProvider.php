<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Adapters\Shapes;
use Illuminate\Support\ServiceProvider;

/** The carriers, each with the part that puts his words about a parcel together. */
final class ShipProvider extends ServiceProvider
{
    private const SHAPES = ['fedex' => Shapes\FedEx::class, 'dhl' => Shapes\Dhl::class, 'ups' => Shapes\Ups::class, 'logestechs' => Shapes\LogesTechs::class];

    public function register(): void
    {
        foreach (self::SHAPES as $key => $shape) {
            $this->app->bind(Known::SHAPE.$key, $shape);
        }
    }
}
