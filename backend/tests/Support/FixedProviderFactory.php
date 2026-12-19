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

/**
 * A factory that hands every account the same reader.
 *
 * For a test with one connection installed, "which account is this reader for" has one
 * answer, and saying it once is clearer than wiring a map. A test that genuinely has two
 * accounts should bind {@see PerConnectionProviderFactory} instead, so that reading the
 * wrong account's server is a visible failure rather than a silent pass.
 */
final class FixedProviderFactory extends ProviderFactory
{
    public function __construct(private readonly OdooProvider $provider)
    {
        parent::__construct(
            http: app(HttpFactory::class),
            cache: app(CacheRepository::class),
            hostGuard: app(HostGuard::class),
            fixtures: app(FixtureStore::class),
        );
    }

    public function for(OdooConnection $connection): OdooProvider
    {
        return $this->provider;
    }
}
