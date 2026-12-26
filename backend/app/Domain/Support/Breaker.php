<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Stops asking a place that keeps failing, and lets one question through after a while to see.
 *
 * closed     -> asked as usual
 * open       -> not asked for `cooldown` seconds, twice as long each time it opens again
 * half_open  -> one question is let through; well closes it, a failure opens it again
 *
 * It is kept in Redis so that every worker and web process sees the same, under a key that names one account and
 * never only its provider.
 */
final class Breaker
{
    public const CLOSED = 'closed';

    public const OPEN = 'open';

    public const HALF_OPEN = 'half_open';

    public function __construct(
        private readonly Cache $cache,
        private readonly string $key,
        private readonly int $failureThreshold = 5,
        private readonly int $cooldownSeconds = 60,
        private readonly int $maxCooldownSeconds = 900,
    ) {}

    public function state(): string
    {
        $state = $this->cache->get($this->stateKey(), self::CLOSED);

        if ($state !== self::OPEN) {
            return $state;
        }

        $openedAt = $this->cache->get($this->openedAtKey());

        if ($openedAt === null) {
            return self::CLOSED;
        }

        $elapsed = CarbonImmutable::now()->diffInSeconds(CarbonImmutable::parse($openedAt), true);

        if ($elapsed >= $this->currentCooldown()) {
            $this->cache->put($this->stateKey(), self::HALF_OPEN, $this->maxCooldownSeconds);

            return self::HALF_OPEN;
        }

        return self::OPEN;
    }

    public function recordSuccess(): void
    {
        $this->cache->forget($this->failuresKey());
        $this->cache->forget($this->openedAtKey());
        $this->cache->forget($this->cooldownKey());
        $this->cache->put($this->stateKey(), self::CLOSED, $this->maxCooldownSeconds);
    }

    public function recordFailure(): void
    {
        $failures = $this->failures() + 1;
        $this->cache->put($this->failuresKey(), $failures, $this->maxCooldownSeconds);

        $wasHalfOpen = $this->cache->get($this->stateKey()) === self::HALF_OPEN;

        if ($failures >= $this->failureThreshold || $wasHalfOpen) {
            // Exponential back-off between successive trips, capped.
            $previous = (int) $this->cache->get($this->cooldownKey(), 0);
            $cooldown = $previous === 0
                ? $this->cooldownSeconds
                : min($previous * 2, $this->maxCooldownSeconds);

            $this->cache->put($this->cooldownKey(), $cooldown, $this->maxCooldownSeconds);
            $this->cache->put($this->stateKey(), self::OPEN, $this->maxCooldownSeconds);
            $this->cache->put($this->openedAtKey(), CarbonImmutable::now()->toIso8601String(), $this->maxCooldownSeconds);
        }
    }

    public function failures(): int
    {
        return (int) $this->cache->get($this->failuresKey(), 0);
    }

    /** When it stopped calling, or null while it is calling. */
    public function openedAt(): ?CarbonImmutable
    {
        $openedAt = $this->state() === self::CLOSED ? null : $this->cache->get($this->openedAtKey());

        return $openedAt === null ? null : CarbonImmutable::parse($openedAt);
    }

    /** From when on it lets a request through again, or null where nothing is being held back. */
    public function retryAt(): ?CarbonImmutable
    {
        return $this->state() === self::OPEN ? $this->openedAt()?->addSeconds($this->currentCooldown()) : null;
    }

    /** How long it still holds back, from the moment it opened. */
    public function secondsLeft(): int
    {
        $openedAt = $this->cache->get($this->openedAtKey());
        $since = $openedAt === null ? $this->currentCooldown() : (int) CarbonImmutable::now()->diffInSeconds(CarbonImmutable::parse($openedAt), true);

        return max(0, $this->currentCooldown() - $since);
    }

    private function currentCooldown(): int
    {
        return (int) $this->cache->get($this->cooldownKey(), $this->cooldownSeconds);
    }

    private function stateKey(): string
    {
        return "{$this->key}:state";
    }

    private function failuresKey(): string
    {
        return "{$this->key}:failures";
    }

    private function openedAtKey(): string
    {
        return "{$this->key}:opened_at";
    }

    private function cooldownKey(): string
    {
        return "{$this->key}:cooldown";
    }
}
