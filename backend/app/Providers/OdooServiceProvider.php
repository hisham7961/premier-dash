<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\CompanyContext;
use App\Domain\Intelligence\SqlMoneyFold;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\DatabaseConversion;
use App\Domain\Money\RateCalendar;
use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooNotConfiguredException;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\Providers\Json2OdooProvider;
use App\Domain\Odoo\Providers\MockOdooProvider;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\OdooConnection;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

class OdooServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One company scope per request/job. Everything — queries, cache keys, exports,
        // notifications — reads the same instance, so a single request can never mix scopes.
        $this->app->scoped(CompanyContext::class, fn () => new CompanyContext);

        $this->app->scoped(CurrencyConverter::class, fn () => CurrencyConverter::make());

        // Both read the same tolerance window from configuration, and both must read it the same
        // way: a calendar built under one window and consulted under another is a calendar that
        // disagrees with the converter about which days have a rate. `RateCalendar::isFresh()`
        // checks for exactly that, and these bindings keep it from happening in the first place.
        // Scoped, not singleton: the calendar memoises its freshness for the life of an instance,
        // and a queue worker that ran for hours would otherwise never notice a rebuild.
        $this->app->scoped(RateCalendar::class, fn () => RateCalendar::make());
        $this->app->scoped(DatabaseConversion::class, fn ($app) => new DatabaseConversion($app->make(RateCalendar::class)));
        $this->app->scoped(SqlMoneyFold::class, fn ($app) => new SqlMoneyFold($app->make(DatabaseConversion::class)));

        $this->app->singleton(FixtureStore::class, fn () => FixtureStore::default());

        $this->app->bind(HostGuard::class, fn () => HostGuard::fromConfig());

        $this->app->bind(OdooConnection::class, function (): OdooConnection {
            $connection = OdooConnection::active();

            if ($connection === null) {
                throw new OdooNotConfiguredException(
                    'No active Odoo connection. Create one in Administration → Odoo connection.'
                );
            }

            return $connection;
        });

        $this->app->bind(CircuitBreaker::class, function ($app): CircuitBreaker {
            $connection = $app->make(OdooConnection::class);

            return new CircuitBreaker(
                cache: $app->make(CacheRepository::class),
                key: (string) $connection->id,
                failureThreshold: (int) config('odoo.circuit.failure_threshold', 5),
                cooldownSeconds: (int) config('odoo.circuit.cooldown_seconds', 60),
                maxCooldownSeconds: (int) config('odoo.circuit.max_cooldown_seconds', 900),
            );
        });

        $this->app->bind(OdooClient::class, function ($app): OdooClient {
            return new OdooClient(
                http: $app->make(HttpFactory::class),
                connection: $app->make(OdooConnection::class),
                breaker: $app->make(CircuitBreaker::class),
                hostGuard: $app->make(HostGuard::class),
            );
        });

        /*
         * The provider swap.
         *
         * The ACTIVE CONNECTION decides, not an environment variable, so switching to live
         * data is an audited change made in the admin panel after the owner authorises a
         * connection test. There is deliberately no automatic fallback from json2 to mock:
         * if the real integration fails, the application reports the failure rather than
         * silently serving fictional numbers in its place.
         */
        $this->app->bind(OdooProvider::class, function ($app): OdooProvider {
            $connection = $app->make(OdooConnection::class);

            return match ($connection->provider) {
                'json2' => new Json2OdooProvider(
                    client: $app->make(OdooClient::class),
                    connection: $connection,
                ),
                default => new MockOdooProvider($app->make(FixtureStore::class)),
            };
        });
    }

    public function boot(): void
    {
        //
    }
}
