<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Adapters\Shapes;
use Illuminate\Support\ServiceProvider;

/** What no manifest of an advertising platform can say as data. */
final class AdsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Known::SHAPE.'meta_creative', Shapes\MetaCreative::class);
        $this->app->bind(Known::SHAPE.'google_ads', Shapes\GoogleAds::class);
        $this->app->bind(Known::SHAPE.'snapchat_ads', Shapes\SnapchatAds::class);
        $this->app->bind(Known::SHAPE.'microsoft_ads', Shapes\MicrosoftAds::class);
        $this->app->bind(Known::SHAPE.'amazon_ads', Shapes\AmazonAds::class);
        $this->app->bind(Known::SHAPE.'ga4', Shapes\GoogleAnalytics::class);
        $this->app->bind(Known::SHAPE.'search_console', Shapes\SearchConsole::class);
        $this->app->bind(Known::SHAPE.'apple_ads', Shapes\AppleAds::class);
    }
}
