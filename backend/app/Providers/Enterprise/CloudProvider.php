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
        'github' => Shapes\GitHub::class, 'aws' => Shapes\Aws::class, 'hetzner' => Shapes\Hetzner::class, 'digitalocean' => Shapes\DigitalOcean::class, 'google_cloud' => Shapes\GoogleCloud::class, 'azure' => Shapes\Azure::class, 'litellm' => Shapes\LiteLlm::class, 'app_store_connect' => Shapes\AppSales::class, 'stripe_billing' => Shapes\StripeBilling::class,
        'grafana' => Shapes\Grafana::class, 'own_telemetry' => Shapes\Prometheus::class,
    ];

    /** Where a cloud names the service it charges for, the unit, and all that tells one line from another. */
    private const CHARGES = [
        'cloudflare' => [['ServiceFamilyName', 'ServiceName'], ['ConsumedUnit', 'PricingUnit'], ['ServiceName', 'ConsumedUnit', 'PricingUnit', 'ChargeDescription', 'SubscriptionId', 'ZoneId']],
    ];

    /** What a provider counts and where it stands, what names a charge, and all that tells one row from another. */
    private const COUNTED = [
        'google_play' => [
            [
                'installs' => [['Daily Device Installs'], 'devices'], 'uninstalls' => [['Daily Device Uninstalls'], 'devices'], 'updates' => [['Daily Device Upgrades'], 'devices'],
                'crashes' => [['Daily Crashes'], 'crashes'], 'not_answering' => [['Daily ANRs'], 'crashes'],
            ],
            [], ['Package Name', 'Country', 'App Version Code'],
        ],
        'openai' => [
            [
                'input_tokens' => [['input_uncached_tokens'], 'tokens'], 'cache_read_tokens' => [['input_cached_tokens'], 'tokens'], 'cache_write_tokens' => [['input_cache_write_tokens'], 'tokens'], 'output_tokens' => [['output_tokens'], 'tokens'],
                'images' => [['images'], 'images'], 'spoken_characters' => [['characters'], 'characters'], 'heard_seconds' => [['seconds'], 'seconds'], 'requests' => [['num_model_requests'], 'requests'],
            ],
            ['line_item'], ['object', 'line_item', 'project_id', 'model'],
        ],
        'openai_embeddings' => [['embedded_tokens' => [['input_tokens'], 'tokens'], 'requests' => [['num_model_requests'], 'requests']], [], ['object', 'project_id', 'model']],
        'anthropic' => [
            [
                'input_tokens' => [['usage.uncached_input_tokens'], 'tokens'], 'cache_read_tokens' => [['usage.cache_read_input_tokens'], 'tokens'],
                'cache_write_tokens' => [['usage.cache_creation.ephemeral_1h_input_tokens', 'usage.cache_creation.ephemeral_5m_input_tokens'], 'tokens'],
                'output_tokens' => [['usage.output_tokens'], 'tokens'], 'web_searches' => [['usage.server_tool_use.web_search_requests'], 'requests'], 'requests' => [['usage.requests'], 'requests'],
            ],
            ['group.model', 'group.cost_type', 'group.token_type'], ['group.product', 'group.model', 'group.cost_type', 'group.token_type'],
        ],
    ];

    public function register(): void
    {
        foreach (self::SHAPES as $key => $shape) {
            $this->app->bind(Known::SHAPE.$key, $shape);
        }

        foreach (self::CHARGES as $key => $how) {
            $this->app->bind(Known::SHAPE.$key, static fn (): Shapes\Charge => new Shapes\Charge(...$how));
        }

        foreach (self::COUNTED as $key => $how) {
            $this->app->bind(Known::SHAPE.$key, static fn (): Shapes\Counted => new Shapes\Counted(...$how));
        }
    }
}
