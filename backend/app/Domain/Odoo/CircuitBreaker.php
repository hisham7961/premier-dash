<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Exceptions\CircuitOpenException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Protects Odoo (and us) from a failing integration hammering the server.
 *
 * closed     -> normal operation
 * open       -> every call is refused immediately for `cooldown` seconds
 * half_open  -> a single probe call is allowed; success closes, failure re-opens
 *
 * State lives in Redis so every worker and web process shares one view.
 */
final class CircuitBreaker
{
    private const STATE_CLOSED = 'closed';

    private const STATE_OPEN = 'open';

    private const STATE_HALF_OPEN = 'half_open';

    public function __construct(
        private readonly Cache $cache,
        private readonly string $key,
        private readonly int $failureThreshold = 5,
        private readonly int $cooldownSeconds = 60,
        private readonly int $maxCooldownSeconds = 900,
    ) {}

    public function state(): string
    {
        $state = $this->cache->get($this->stateKey(), self::STATE_CLOSED);

        if ($state !== self::STATE_OPEN) {
            return $state;
        }

        $openedAt = $this->cache->get($this->openedAtKey());

        if ($openedAt === null) {
            return self::STATE_CLOSED;
        }

        $elapsed = CarbonImmutable::now()->diffInSeconds(CarbonImmutable::parse($openedAt), true);

        if ($elapsed >= $this->currentCooldown()) {
            $this->cache->put($this->stateKey(), self::STATE_HALF_OPEN, $this->maxCooldownSeconds);

            return self::STATE_HALF_OPEN;
        }

        return self::STATE_OPEN;
    }

    /**
     * @throws CircuitOpenException
     */
    public function assertClosed(): void
    {
        if ($this->state() === self::STATE_OPEN) {
            $retryIn = max(0, $this->currentCooldown() - $this->secondsSinceOpened());

            throw new CircuitOpenException(
                "Odoo integration circuit is open; refusing to call. Retry in {$retryIn}s.",
                ['retry_after_seconds' => $retryIn, 'consecutive_failures' => $this->failures()],
            );
        }
    }

    public function recordSuccess(): void
    {
        $this->cache->forget($this->failuresKey());
        $this->cache->forget($this->openedAtKey());
        $this->cache->forget($this->cooldownKey());
        $this->cache->put($this->stateKey(), self::STATE_CLOSED, $this->maxCooldownSeconds);
    }

    public function recordFailure(): void
    {
        $failures = $this->failures() + 1;
        $this->cache->put($this->failuresKey(), $failures, $this->maxCooldownSeconds);

        $wasHalfOpen = $this->cache->get($this->stateKey()) === self::STATE_HALF_OPEN;

        if ($failures >= $this->failureThreshold || $wasHalfOpen) {
            // Exponential back-off between successive trips, capped.
            $previous = (int) $this->cache->get($this->cooldownKey(), 0);
            $cooldown = $previous === 0
                ? $this->cooldownSeconds
                : min($previous * 2, $this->maxCooldownSeconds);

            $this->cache->put($this->cooldownKey(), $cooldown, $this->maxCooldownSeconds);
            $this->cache->put($this->stateKey(), self::STATE_OPEN, $this->maxCooldownSeconds);
            $this->cache->put($this->openedAtKey(), CarbonImmutable::now()->toIso8601String(), $this->maxCooldownSeconds);
        }
    }

    public function failures(): int
    {
        return (int) $this->cache->get($this->failuresKey(), 0);
    }

    public function reset(): void
    {
        $this->recordSuccess();
    }

    private function currentCooldown(): int
    {
        return (int) $this->cache->get($this->cooldownKey(), $this->cooldownSeconds);
    }

    private function secondsSinceOpened(): int
    {
        $openedAt = $this->cache->get($this->openedAtKey());

        if ($openedAt === null) {
            return $this->currentCooldown();
        }

        return (int) CarbonImmutable::now()->diffInSeconds(CarbonImmutable::parse($openedAt), true);
    }

    private function stateKey(): string
    {
        return "odoo:circuit:{$this->key}:state";
    }

    private function failuresKey(): string
    {
        return "odoo:circuit:{$this->key}:failures";
    }

    private function openedAtKey(): string
    {
        return "odoo:circuit:{$this->key}:opened_at";
    }

    private function cooldownKey(): string
    {
        return "odoo:circuit:{$this->key}:cooldown";
    }
}
