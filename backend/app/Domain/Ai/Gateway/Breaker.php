<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Stops asking a gateway that has stopped answering.
 *
 * Timeouts bound one call. They do nothing about the tenth. A LiteLLM proxy that is down
 * answers every request the same way — by not answering — and each caller pays the full read
 * timeout to find that out. With the sixty-second default, ten questions asked while the
 * gateway is dead hold ten workers for ten minutes between them, and every one of those
 * readers waits a minute to be told what the first reader already knew (GW-03). §24 asks for
 * health, timeouts, retries, circuit breaking and budgets; this is the fourth of those, and it
 * was the one that was missing.
 *
 * **What it counts.** Only the four failures that describe the gateway's own health:
 * unreachable, timeout, gateway error, provider outage. A rejected key, a model that does not
 * exist, a question wider than the context window, a spent budget — none of those says the
 * gateway is unwell, and all of them already fail in milliseconds. Pausing on a rate limit
 * would be worse than useless: `retry-after` already says how long to wait, and the gateway is
 * answering perfectly well.
 *
 * **Half-open, with one trial.** Tripping records a deadline, and the counter is left one
 * short of the threshold with the same lifetime. So the first call after the cooldown goes
 * through — the trial — and if it fails the breaker trips again at once rather than waiting
 * for another four slow failures. A single success clears both keys outright.
 *
 * **Bound to the configuration.** Keyed by `AiGateway::fingerprint()`, like every other piece
 * of recorded gateway state: changing the address or the key is a different gateway, and a
 * pause earned by the old one must not be served against the new one.
 *
 * **It can only reduce work.** Everything here is cache reads and writes against keys with a
 * lifetime of at most a cooldown. If the cache is cold, the breaker is closed, which is the
 * behaviour the application had before it existed. It never holds a call back when the
 * gateway is healthy, and the dashboard does not consult it at all.
 */
final class Breaker
{
    /**
     * The failures that count towards tripping.
     *
     * Deliberately not `AiFailure::worthRetrying()`, which includes rate limiting: a rate
     * limit is a healthy gateway saying "not so fast", and pausing every caller for a minute
     * over one is a self-inflicted outage.
     *
     * @var list<string>
     */
    public const COUNTED = [
        AiFailure::UNREACHABLE,
        AiFailure::TIMEOUT,
        AiFailure::GATEWAY_ERROR,
        AiFailure::PROVIDER_FAILURE,
    ];

    /** Consecutive counted failures that trip it. */
    public static function threshold(): int
    {
        return max(2, min(50, (int) config('premier.ai.breaker.failures', 4)));
    }

    /** How long it stays open, in seconds. */
    public static function cooldown(): int
    {
        return max(5, min(3600, (int) config('premier.ai.breaker.cooldown_seconds', 60)));
    }

    /**
     * How long an uninterrupted run of failures counts for.
     *
     * Without a window, four failures a week apart would trip it. Never shorter than the
     * cooldown, because the trial failure has to land while the armed counter is still there.
     */
    public static function window(): int
    {
        return max(self::cooldown(), min(3600, (int) config('premier.ai.breaker.window_seconds', 120)));
    }

    public static function enabled(): bool
    {
        return (bool) config('premier.ai.breaker.enabled', true);
    }

    /**
     * Refuse the call outright while the breaker is open.
     *
     * @throws AiGatewayException
     */
    public static function guard(): void
    {
        $seconds = self::opensIn();

        if ($seconds === null) {
            return;
        }

        throw new AiGatewayException(
            AiFailure::CIRCUIT_OPEN,
            'The AI gateway failed repeatedly; calls to it are paused for another '.$seconds.'s.',
            null,
            $seconds,
        );
    }

    /** Seconds until the breaker closes, or null when it is not open. */
    public static function opensIn(): ?int
    {
        if (! self::enabled()) {
            return null;
        }

        $until = Cache::get(self::key('until'));

        if (! is_numeric($until)) {
            return null;
        }

        $seconds = (int) $until - self::now();

        return $seconds > 0 ? $seconds : null;
    }

    /** The moment it closes, the same however often it is asked for, or null when it is not open. */
    public static function closesAt(): ?CarbonImmutable
    {
        return self::opensIn() === null ? null : CarbonImmutable::createFromTimestamp((int) Cache::get(self::key('until')), now()->getTimezone());
    }

    /** The gateway answered. Whatever it answered, it is alive. */
    public static function recordSuccess(): void
    {
        if (! self::enabled()) {
            return;
        }

        Cache::forget(self::key('fails'));
        Cache::forget(self::key('until'));
    }

    /**
     * Note a failure, and trip if this was the one that reached the threshold.
     *
     * Failures outside `COUNTED` are not merely uncounted — they clear the run, because the
     * gateway answered them. A 404 between two timeouts proves it is up.
     */
    public static function recordFailure(string $failure): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! in_array($failure, self::COUNTED, true)) {
            // Not a health failure — and it is only recorded at all because the gateway
            // answered it. A rate limit or a rejected key is an answer; the run is over.
            Cache::forget(self::key('fails'));

            return;
        }

        $fails = (int) Cache::get(self::key('fails'), 0) + 1;
        $threshold = self::threshold();

        if ($fails < $threshold) {
            Cache::put(self::key('fails'), $fails, self::window());

            return;
        }

        $cooldown = self::cooldown();
        Cache::put(self::key('until'), self::now() + $cooldown, $cooldown);
        // Armed one short, so the first failure after the cooldown — the trial call — trips it
        // again immediately instead of buying the dead gateway another full run.
        Cache::put(self::key('fails'), $threshold - 1, $cooldown + self::window());
    }

    /** Clear the breaker by hand: the owner has checked the gateway and it answered. */
    public static function reset(): void
    {
        self::recordSuccess();
    }

    /**
     * What a screen should say about it.
     *
     * @return array{state: string, failures: int, threshold: int, opens_in: int|null}
     */
    public static function state(): array
    {
        $opensIn = self::opensIn();
        $fails = self::enabled() ? (int) Cache::get(self::key('fails'), 0) : 0;

        return [
            'state' => match (true) {
                ! self::enabled() => 'off',
                $opensIn !== null => 'open',
                $fails > 0 => 'failing',
                default => 'closed',
            },
            'failures' => $fails,
            'threshold' => self::threshold(),
            'opens_in' => $opensIn,
        ];
    }

    private static function key(string $part): string
    {
        return 'ai_breaker:'.AiGateway::fingerprint().':'.$part;
    }

    private static function now(): int
    {
        return (int) now()->getTimestamp();
    }
}
