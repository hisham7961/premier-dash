<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Adapters\Shapes;
use Illuminate\Support\ServiceProvider;

/** What payment companies, wallets and banks tell in several places of one thing, by the key their manifests name. */
final class PayProvider extends ServiceProvider
{
    private const SHAPES = ['tamara' => Shapes\Tamara::class, 'tabby' => Shapes\Tabby::class, 'myfatoorah' => Shapes\MyFatoorah::class, 'paypal' => Shapes\PayPal::class, 'stripe' => Shapes\Stripe::class];

    public function register(): void
    {
        foreach (self::SHAPES as $key => $shape) {
            $this->app->bind(Known::SHAPE.$key, $shape);
        }
    }
}
