<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Adapters\Shapes;
use Illuminate\Support\ServiceProvider;

/** What the providers of code, servers, models, apps and watching tell in several places of one thing, by the key their manifests name. */
final class CloudProvider extends ServiceProvider
{
    private const SHAPES = [
        'github' => Shapes\GitHub::class, 'aws' => Shapes\Aws::class,
    ];

    public function register(): void
    {
        foreach (self::SHAPES as $key => $shape) {
            $this->app->bind(Known::SHAPE.$key, $shape);
        }
    }
}
