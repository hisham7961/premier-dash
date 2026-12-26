<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Exceptions\CircuitOpenException;
use App\Domain\Support\Breaker;
use App\Models\OdooConnection;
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
    public const STATE_CLOSED = Breaker::CLOSED;

    public const STATE_OPEN = Breaker::OPEN;

    public const STATE_HALF_OPEN = Breaker::HALF_OPEN;

    private readonly Breaker $breaker;

    public function __construct(Cache $cache, string $key, int $failureThreshold = 5, int $cooldownSeconds = 60, int $maxCooldownSeconds = 900)
    {
        $this->breaker = new Breaker($cache, "odoo:circuit:{$key}", $failureThreshold, $cooldownSeconds, $maxCooldownSeconds);
    }

    /**
     * The breaker of one account, keyed by its id.
     *
     * Whoever calls Odoo, and whoever says on a screen whether an account is paused, comes through
     * here. There is no second place where that is kept that could say something else.
     */
    public static function of(OdooConnection $connection, ?Cache $cache = null): self
    {
        return new self(
            cache: $cache ?? app(Cache::class),
            key: (string) $connection->id,
            failureThreshold: (int) config('odoo.circuit.failure_threshold', 5),
            cooldownSeconds: (int) config('odoo.circuit.cooldown_seconds', 60),
            maxCooldownSeconds: (int) config('odoo.circuit.max_cooldown_seconds', 900),
        );
    }

    public function state(): string
    {
        return $this->breaker->state();
    }

    /**
     * @throws CircuitOpenException
     */
    public function assertClosed(): void
    {
        if ($this->state() === self::STATE_OPEN) {
            $retryIn = $this->breaker->secondsLeft();

            throw new CircuitOpenException(
                "Odoo integration circuit is open; refusing to call. Retry in {$retryIn}s.",
                ['retry_after_seconds' => $retryIn, 'consecutive_failures' => $this->failures()],
            );
        }
    }

    public function recordSuccess(): void
    {
        $this->breaker->recordSuccess();
    }

    public function recordFailure(): void
    {
        $this->breaker->recordFailure();
    }

    public function failures(): int
    {
        return $this->breaker->failures();
    }

    /** When it stopped calling, or null while it is calling. */
    public function openedAt(): ?CarbonImmutable
    {
        return $this->breaker->openedAt();
    }

    /** From when on it lets a request through again, or null where nothing is being held back. */
    public function retryAt(): ?CarbonImmutable
    {
        return $this->breaker->retryAt();
    }

    public function reset(): void
    {
        $this->breaker->recordSuccess();
    }
}
