<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\OdooConnection;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;

/**
 * One reader per account, and nothing for an account that was not registered.
 *
 * This is the shape a multi-account test needs. An unregistered id throws rather than
 * falling back, because a fallback is how the defect this exists to catch went unnoticed:
 * the sync asked for one account, was handed another, and reported success.
 */
final class PerConnectionProviderFactory extends ProviderFactory
{
    /** @var array<int, OdooProvider> */
    private array $providers;

    /** @var list<int> */
    public array $asked = [];

    /**
     * @param  array<int, OdooProvider>  $providers  connection id => the reader for it
     */
    public function __construct(array $providers)
    {
        $this->providers = $providers;

        parent::__construct(
            http: app(HttpFactory::class),
            cache: app(CacheRepository::class),
            hostGuard: app(HostGuard::class),
            fixtures: app(FixtureStore::class),
        );
    }

    public function for(OdooConnection $connection): OdooProvider
    {
        $this->asked[] = $connection->id;

        return $this->providers[$connection->id]
            ?? throw new RuntimeException(
                "No reader was registered for connection {$connection->id} ({$connection->name}). "
                .'Something asked for an account this test did not set up.'
            );
    }
}
