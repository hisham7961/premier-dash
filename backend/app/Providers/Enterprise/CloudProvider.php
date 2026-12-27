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
        'github' => Shapes\GitHub::class, 'aws' => Shapes\Aws::class, 'hetzner' => Shapes\Hetzner::class, 'digitalocean' => Shapes\DigitalOcean::class, 'google_cloud' => Shapes\GoogleCloud::class, 'azure' => Shapes\Azure::class,
    ];

    /** Where a cloud names the service it charges for, the unit, and all that tells one line from another. */
    private const CHARGES = [
        'cloudflare' => [['ServiceFamilyName', 'ServiceName'], ['ConsumedUnit', 'PricingUnit'], ['ServiceName', 'ConsumedUnit', 'PricingUnit', 'ChargeDescription', 'SubscriptionId', 'ZoneId']],
    ];

    public function register(): void
    {
        foreach (self::SHAPES as $key => $shape) {
            $this->app->bind(Known::SHAPE.$key, $shape);
        }

        foreach (self::CHARGES as $key => $how) {
            $this->app->bind(Known::SHAPE.$key, static fn (): Shapes\Charge => new Shapes\Charge(...$how));
        }
    }
}
