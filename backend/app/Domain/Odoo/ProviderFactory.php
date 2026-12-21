<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Providers\LiveOdooProvider;
use App\Domain\Odoo\Providers\MockOdooProvider;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Odoo\Wire\Json2Wire;
use App\Domain\Odoo\Wire\JsonRpcWire;
use App\Domain\Odoo\Wire\OdooWire;
use App\Domain\Odoo\Wire\XmlRpcWire;
use App\Models\OdooConnection;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Builds the reader for ONE named Odoo account.
 *
 * Why this class exists.
 *
 * The container used to bind `OdooProvider` to whatever `OdooConnection::active()` returned,
 * and three queued jobs — each of which already carried the id of the account it was queued
 * for — then asked the container for "the" provider. With a single connection installed the
 * two always agreed. With two, they did not: a sync queued for the second account read the
 * FIRST account's server and wrote what it read into the mirror under the second account's
 * id, stamped `synced_at`, overwriting that account's own records with another business's.
 * A probe against this repository reproduced it exactly — a row at
 * `(odoo_connection_id = 2, odoo_id = 1)` named `Company read from Test`, where `Test` is
 * connection 1. Nothing reported an error; the sync said it succeeded.
 *
 * So the account is no longer implicit. A caller that knows which account it means says so,
 * and gets a reader wired to that account's base URL, database, credentials, circuit breaker
 * and page size — nobody else's. The container binding below is kept for the handful of
 * ambient callers (the console commands' default, the data-source badge) and is itself built
 * through this same factory, so there is one construction path rather than two.
 *
 * It is also the seam V3 §10 needs: choosing a version-aware adapter is a decision about one
 * connection — its detected version, edition and transport — and this is where that decision
 * belongs once those adapters exist.
 */
class ProviderFactory
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly CacheRepository $cache,
        private readonly HostGuard $hostGuard,
        private readonly FixtureStore $fixtures,
    ) {}

    /**
     * The reader for this account, and only this account.
     */
    public function for(OdooConnection $connection): OdooProvider
    {
        return match ($connection->provider) {
            'json2' => new LiveOdooProvider(
                client: $this->clientFor($connection),
                connection: $connection,
            ),
            // The demo dataset is not an account's data, so there is nothing to key it by.
            default => new MockOdooProvider($this->fixtures),
        };
    }

    /**
     * How this account speaks — V4's P2.
     *
     * `provider` says whether an account reads a live server or the demo fixtures; `protocol` says
     * which wire a live one speaks. They were one column and one assumption until the owner
     * reported that the screen offers no way to choose a protocol and that *"not every Odoo
     * installation uses JSON-2"* — which is true in the strongest sense: `/json/2/` arrived in
     * Odoo 19, so against 18 and earlier that assumption is a 404 on every call.
     *
     * An unknown value falls back to JSON-2 rather than throwing. The column is checked by the
     * database, so an unknown one means somebody has gone round it, and the fallback is the
     * behaviour every account had before the column existed.
     */
    public function wireFor(OdooConnection $connection): OdooWire
    {
        return match ($connection->protocol) {
            OdooProtocol::JSONRPC => new JsonRpcWire,
            OdooProtocol::XMLRPC => new XmlRpcWire,
            default => new Json2Wire,
        };
    }

    /**
     * The HTTP client for this account: its URL, its key, its timeouts, its breaker.
     */
    public function clientFor(OdooConnection $connection): OdooClient
    {
        return new OdooClient(
            http: $this->http,
            connection: $connection,
            breaker: $this->breakerFor($connection),
            hostGuard: $this->hostGuard,
            wire: $this->wireFor($connection),
        );
    }

    /**
     * One breaker per account, keyed by its id.
     *
     * This is what keeps V3 §9's "disabling one connection must not interrupt other
     * connections" true of failure as well: an account whose server is down trips its own
     * breaker and stops being called, while every other account keeps being read.
     */
    public function breakerFor(OdooConnection $connection): CircuitBreaker
    {
        return new CircuitBreaker(
            cache: $this->cache,
            key: (string) $connection->id,
            failureThreshold: (int) config('odoo.circuit.failure_threshold', 5),
            cooldownSeconds: (int) config('odoo.circuit.cooldown_seconds', 60),
            maxCooldownSeconds: (int) config('odoo.circuit.max_cooldown_seconds', 900),
        );
    }
}
