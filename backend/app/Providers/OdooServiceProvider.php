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
use App\Domain\Odoo\ProviderFactory;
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

        /*
         * Every reader is built for ONE named account. The factory is the only place that
         * knows how, so a caller holding a connection can get its reader directly instead of
         * asking the container for "the" provider and being handed another account's.
         */
        $this->app->bind(ProviderFactory::class, fn ($app): ProviderFactory => new ProviderFactory(
            http: $app->make(HttpFactory::class),
            cache: $app->make(CacheRepository::class),
            hostGuard: $app->make(HostGuard::class),
            fixtures: $app->make(FixtureStore::class),
        ));

        /*
         * The ambient bindings, for the callers that genuinely mean "the installed account":
         * the console commands' default when no --connection is given, and the data-source
         * badge. Each is built through the factory above, so there is one construction path.
         *
         * Anything that already knows which account it means — a queued sync, a capability
         * probe, a connection test — must NOT use these. It resolves ProviderFactory and asks
         * for that account by name. With more than one connection installed, these bindings
         * answer for whichever one `active()` returns, which is nobody's business but its own.
         */
        $this->app->bind(CircuitBreaker::class, fn ($app): CircuitBreaker => $app->make(ProviderFactory::class)
            ->breakerFor($app->make(OdooConnection::class)));

        $this->app->bind(OdooClient::class, fn ($app): OdooClient => $app->make(ProviderFactory::class)
            ->clientFor($app->make(OdooConnection::class)));

        /*
         * The provider swap.
         *
         * The CONNECTION decides, not an environment variable, so switching to live data is
         * an audited change made in the admin panel after the owner authorises a connection
         * test. There is deliberately no automatic fallback from json2 to mock: if the real
         * integration fails, the application reports the failure rather than silently serving
         * fictional numbers in its place.
         */
        $this->app->bind(
            OdooProvider::class,
            fn ($app): OdooProvider => $app->make(ProviderFactory::class)->for($app->make(OdooConnection::class)),
        );
    }

    public function boot(): void
    {
        //
    }
}
