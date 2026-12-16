<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Contracts\SubscriptionBillingProvider;

/**
 * The external billing systems this deployment has been authorised to read.
 *
 * Empty. Deliberately, and by default: no connector ships with the platform, the container
 * registers none, and `configured()` answers an empty list on every installation until someone
 * writes an implementation of `SubscriptionBillingProvider` and the owner authorises its
 * credential. §17's instruction is to *provide the interface*, not to connect anything — and
 * §12's is blunter: the runtime may not choose arbitrary hosts to talk to.
 *
 * It is a resolved object rather than a static list so that a test can register a fake without
 * leaving it behind for the next test, and so that nothing can register a connector by writing
 * to a global from a request.
 */
final class SubscriptionConnectors
{
    /** @var list<SubscriptionBillingProvider> */
    private array $providers = [];

    public function register(SubscriptionBillingProvider $provider): void
    {
        $this->providers[] = $provider;
    }

    /**
     * Every registered connector, configured or not.
     *
     * @return list<SubscriptionBillingProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * Only the ones with a credential behind them.
     *
     * A registered connector that is not configured is not a source. It is a name on a screen,
     * and a subscription figure built on it would have nothing behind it.
     *
     * @return list<SubscriptionBillingProvider>
     */
    public function configured(): array
    {
        return array_values(array_filter($this->providers, fn (SubscriptionBillingProvider $p) => $p->isConfigured()));
    }

    public function hasConfigured(): bool
    {
        return $this->configured() !== [];
    }

    /**
     * @return array{registered:int, configured:list<string>}
     */
    public function describe(): array
    {
        return [
            'registered' => count($this->providers),
            'configured' => array_map(fn (SubscriptionBillingProvider $p) => $p->name(), $this->configured()),
        ];
    }
}
