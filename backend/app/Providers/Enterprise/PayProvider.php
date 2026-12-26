<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Adapters\Shapes;
use Illuminate\Support\ServiceProvider;

/** What payment companies, wallets and banks tell in several places of one thing, by the key their manifests name. */
final class PayProvider extends ServiceProvider
{
    private const SHAPES = [
        'stripe' => Shapes\Stripe::class, 'paypal' => Shapes\PayPal::class, 'myfatoorah' => Shapes\MyFatoorah::class, 'tabby' => Shapes\Tabby::class, 'tamara' => Shapes\Tamara::class,
    ];

    /** Where an account tells its kinds of balance side by side. */
    private const HOLDINGS = [
        'wise' => ['available' => 'amount', 'booked' => 'cashAmount', 'reserved' => 'reservedAmount'],
        'mercury' => ['available' => 'availableBalance', 'booked' => 'currentBalance'],
    ];

    public function register(): void
    {
        foreach (self::SHAPES as $key => $shape) {
            $this->app->bind(Known::SHAPE.$key, $shape);
        }

        foreach (self::HOLDINGS as $key => $kinds) {
            $this->app->bind(Known::SHAPE.$key, static fn (): Shapes\Holdings => new Shapes\Holdings($kinds));
        }
    }
}
