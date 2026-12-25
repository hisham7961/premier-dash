<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\NobodySpends;
use App\Domain\Access\Permissions;
use App\Domain\Access\SpendsForAnEmployee;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Business\Practice\BooksOfInvention;
use App\Domain\Intelligence\SqlMoneyFold;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\DatabaseConversion;
use App\Domain\Money\RateCalendar;
use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\ConnectionRetention;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooNotConfiguredException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\PrivateNetwork\NeverReached;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\SubscriptionConnectors;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Support\HostNames;
use App\Domain\Support\ReservedHosts;
use App\Domain\Sync\Practice\ReadsBooksOfInvention;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\User;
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

        // Which engagement an outside adviser is acting under. Both scopes ask it, so all three are
        // one instance for a request or a job, and none outlives it.
        $this->app->scoped(EngagementInForce::class);

        // V4 §29's legal scope, resolved once per request beside the company one and reading it:
        // a legal entity's access is derived from the company grants `user_company_access`
        // already carries, so there is one grant to audit. Scoped for the same reason —
        // `LegalEntityScope`, the cache fingerprint and every legal query read the same
        // instance, and a request that resolved it twice could answer two of its own queries
        // from two different scopes.
        $this->app->scoped(
            LegalEntityContext::class,
            fn ($app) => new LegalEntityContext($app->make(CompanyContext::class)),
        );

        // Whose companies this request is about, for a permission that was given for one of them.
        $this->app->scoped(AuthorityInView::class);
        $this->app->scoped(AuthorityCeiling::class);
        // The workforce center answers it, where it is there.
        $this->app->bindIf(SpendsForAnEmployee::class, NobodySpends::class);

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
        $this->app->bind(BooksOfInvention::class, ReadsBooksOfInvention::class);

        // Zero external billing connectors, which is the whole point: §17 asks for the interface
        // so a company whose subscriptions live outside Odoo can be read one day, and forbids
        // inventing subscription records in the meantime. Scoped rather than singleton so a test
        // that registers a fake cannot leave it registered for the next one.
        $this->app->scoped(SubscriptionConnectors::class, fn () => new SubscriptionConnectors);

        $this->app->bind(HostGuard::class, fn () => HostGuard::fromConfig());

        // What this platform stands on, by name. An approval of an address inside opens none of them.
        $this->app->singleton(NeverReached::class, fn ($app) => new NeverReached(
            $app->make(HostNames::class),
            static fn (): array => self::hostsOfOwnServices(),
            NeverReached::interfacesOfThisMachine(...),
        ));

        $this->app->bind(PrivateDestinations::class, static fn ($app): PrivateDestinations => new PrivateDestinations(
            $app->make(HostNames::class),
            $app->make(NeverReached::class),
            static function (string $action, OdooConnection $connection, array $context, ?User $by) use ($app): void {
                $app->make(AuditLogger::class)->log($action, $connection, context: $context, actor: $by);
            },
            static fn (User $one): bool => $one->hasPermission(Permissions::ADMIN_VIEW) && $one->hasPermission(Permissions::ADMIN_APPROVE_PRIVATE_ODOO),
        ));

        $this->app->singleton(ReservedHosts::class, static function ($app): ReservedHosts {
            $reserved = new ReservedHosts;
            $reserved->keep(static fn (string $host): bool => $app->make(PrivateDestinations::class)->holds($host));

            return $reserved;
        });

        /*
         * The ambient account, for the bindings below.
         *
         * This is deliberately NOT a container binding of OdooConnection::class. Laravel's
         * implicit route-model binding resolves a typed route parameter through the
         * container, so binding the model class meant that every
         * /admin/odoo/{connection} route resolved "the active connection" before the route
         * key was even looked at — and threw when there was none. The Integration Center
         * exists precisely to administer accounts that are disabled or not yet live, and a
         * newly added one starts disabled, so that route-model binding has to work when
         * `active()` answers null.
         */
        $ambient = static function (): OdooConnection {
            $connection = OdooConnection::active();

            if ($connection === null) {
                throw new OdooNotConfiguredException(
                    'No active Odoo connection. Create one on the Odoo connection page of Administration.'
                );
            }

            return $connection;
        };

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
            ->breakerFor($ambient()));

        $this->app->bind(OdooClient::class, fn ($app): OdooClient => $app->make(ProviderFactory::class)
            ->clientFor($ambient()));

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
            fn ($app): OdooProvider => $app->make(ProviderFactory::class)->for($ambient()),
        );
    }

    public function boot(): void
    {
        /*
         * Deleting a connection is guarded, from here.
         *
         * Every one of the 35 foreign keys referencing `odoo_connections.id` is ON DELETE
         * CASCADE, and `companies` is one of them with 33 more cascading keys of its own, so
         * `$connection->delete()` would take every mirrored invoice, payment, order,
         * customer and product of that account — and with them the owner's own sales
         * targets, inventory thresholds, notification rules, tax settings and per-company
         * staff access, none of which can be re-read from Odoo.
         *
         * A model event, so the guard holds on every path: an endpoint, a console script, a
         * queued job, a tinker session. Registered here rather than in the model's `booted()`
         * because a model may not import the Odoo layer (ARCHITECTURE.md rule 1, enforced by
         * LayeringTest).
         */
        OdooConnection::deleting(static function (OdooConnection $connection): void {
            ConnectionRetention::assertSafeToDelete($connection);
        });

        // For the same reason a record of what an account offers is told here what it has to offer.
        OdooCapability::cannotDoWithout(ModelRegistry::missingFrom(...));
    }

    /**
     * The database, Redis, the mail server, the AI gateway, the malware scanner and the store of files.
     *
     * @return list<string>
     */
    private static function hostsOfOwnServices(): array
    {
        $named = [];

        foreach ([...(array) config('database.connections'), ...(array) config('database.redis'), ...(array) config('mail.mailers'), ...(array) config('filesystems.disks')] as $one) {
            foreach (['host', 'url', 'endpoint'] as $key) {
                $named = [...$named, ...(is_array($one) ? (array) ($one[$key] ?? []) : [])];
            }
        }

        $named = [...$named, AiGateway::baseUrl(), (string) config('premier.ai.attachments.clamav.address')];

        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $address): string => trim((string) (parse_url(str_contains((string) $address, '://') ? (string) $address : 'tcp://'.$address, PHP_URL_HOST) ?: ''), '[]'),
            $named,
        ))));
    }
}
