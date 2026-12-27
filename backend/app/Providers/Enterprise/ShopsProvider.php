<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Adapters\AmazonSeller;
use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Adapters\MagentoOrder;
use App\Domain\Connect\Adapters\NoonOrder;
use App\Domain\Connect\Adapters\OneOfEach;
use App\Domain\Connect\Adapters\ShopifyPayout;
use App\Domain\Connect\Adapters\TrendyolSeller;
use App\Domain\Connect\Adapters\WooCommerceOrder;
use Illuminate\Support\ServiceProvider;

/** What no manifest of a store or a marketplace can say as data. */
final class ShopsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Known::SHAPE.'zid_refunds', static fn (): OneOfEach => new OneOfEach('@refunds'));
        $this->app->bind(Known::SHAPE.'shopify_refunds', static fn (): OneOfEach => new OneOfEach('@refunds'));
        $this->app->bind(Known::SHAPE.'bigcommerce_refunds', static fn (): OneOfEach => new OneOfEach('@refunds'));
        $this->app->bind(Known::SHAPE.'bigcommerce_variants', static fn (): OneOfEach => new OneOfEach('variants'));
        $this->app->bind(Known::SHAPE.'woocommerce_order', WooCommerceOrder::class);
        $this->app->bind(Known::SHAPE.'amazon_seller', AmazonSeller::class);
        $this->app->bind(Known::SHAPE.'noon_order', NoonOrder::class);
        $this->app->bind(Known::SHAPE.'magento_order', MagentoOrder::class);
        $this->app->bind(Known::SHAPE.'shopify_payout', ShopifyPayout::class);
        $this->app->bind(Known::SHAPE.'trendyol_seller', TrendyolSeller::class);
    }
}
