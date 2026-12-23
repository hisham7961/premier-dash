<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Support\Redactor;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * How one Odoo account is doing, written by what happened to it.
 *
 * It used to be written by a test and by nothing else, so an account whose key Odoo refused went on
 * being called healthy until somebody pressed the button again. Every reading of a dataset now says
 * what it found out about the account it went through. What it found out about the dataset stays with
 * the dataset: a model the user may not read is no sick account.
 *
 * Demonstration data writes nothing here. It answers for no server.
 *
 * `circuit_state` on the row is not read by anybody: whether an account is paused is the breaker's to
 * say, and it is asked.
 */
final class AccountHealth
{
    public const UNKNOWN = 'unknown';

    public const HEALTHY = 'healthy';

    public const DEGRADED = 'degraded';

    public const FAILING = 'failing';

    /** What an account looks like that nobody has asked anything yet. */
    public const NOT_ASKED = [
        'health_state' => self::UNKNOWN, 'last_health_check_at' => null,
        'last_error' => null, 'last_error_code' => null, 'consecutive_failures' => 0,
    ];

    /**
     * The account let its user in and gave what was asked for.
     *
     * That ends whatever was wrong with it. Only an account whose last test found something missing
     * that every synchronisation needs stays short of healthy.
     */
    public static function readingWorked(OdooConnection $connection, OdooProvider $provider): void
    {
        if ($provider->isDemo()) {
            return;
        }

        $lacksSomething = $connection->capability_ladder !== null && ! CapabilityLadder::storedIsVerified($connection);

        self::write($connection, [
            'health_state' => $lacksSomething ? self::DEGRADED : self::HEALTHY,
            'last_health_check_at' => CarbonImmutable::now(),
            'last_error' => null,
            'last_error_code' => null,
            'consecutive_failures' => 0,
        ]);
    }

    /**
     * The account could not be read at all, and this is what stood in the way.
     *
     * A refusal is final until somebody changes something. A server that is slow or down may answer
     * the next time, so it counts as failing only once the protective pause has set in.
     */
    public static function readingFailed(OdooConnection $connection, OdooProvider $provider, OdooException $e): void
    {
        $kind = $e->kind();

        if ($provider->isDemo() || ! SyncFailure::isOfTheAccount($kind)) {
            return;
        }

        $before = OdooConnection::query()->whereKey($connection->id)->first(['health_state', 'consecutive_failures', 'last_error', 'last_error_code']);
        $failing = SyncFailure::isPermanent($kind)
            || $before?->health_state === self::FAILING
            || CircuitBreaker::of($connection)->state() !== CircuitBreaker::STATE_CLOSED;

        self::write($connection, [
            'health_state' => $failing ? self::FAILING : self::DEGRADED,
            'last_health_check_at' => CarbonImmutable::now(),
            'consecutive_failures' => (int) $before?->consecutive_failures + 1,
            // A pause says only that it went wrong before. What went wrong is what is worth reading.
            ...($kind === 'circuit_open' && $before?->last_error_code !== null ? [] : [
                'last_error' => mb_substr(Redactor::string($e->getMessage()), 0, 1000),
                'last_error_code' => mb_substr($kind, 0, 48),
            ]),
        ]);
    }

    /**
     * What a client is told of it.
     *
     * @return array{state: string, checked_at: ?string, consecutive_failures: int, circuit_state: string, circuit_opened_at: ?string, retry_at: ?string, last_error: ?string, reason: ?array<string, mixed>}
     */
    public static function of(OdooConnection $connection): array
    {
        $breaker = CircuitBreaker::of($connection);

        return [
            'state' => (string) $connection->health_state,
            'checked_at' => $connection->last_health_check_at?->toIso8601String(),
            'consecutive_failures' => (int) $connection->consecutive_failures,
            'circuit_state' => $breaker->state(),
            'circuit_opened_at' => $breaker->openedAt()?->toIso8601String(),
            'retry_at' => $breaker->retryAt()?->toIso8601String(),
            'last_error' => $connection->last_error,
            // The same in both languages, with what to do about it. The line above is Odoo's own or
            // this platform's, and comes in English.
            'reason' => $connection->last_error_code === null ? null : SyncFailure::describe($connection->last_error_code),
        ];
    }

    /**
     * Written past the model, because a reading can take half an hour and the row may have moved on.
     *
     * Only onto the account that was read: one that was given another key or another address meanwhile
     * is another account, and nothing has been found out about it yet.
     *
     * @param  array<string, mixed>  $values
     */
    private static function write(OdooConnection $connection, array $values): void
    {
        $written = OdooConnection::query()
            ->whereKey($connection->id)
            ->where('base_url', $connection->getRawOriginal('base_url'))
            ->whereRaw('api_key_encrypted is not distinct from ?', [$connection->getRawOriginal('api_key_encrypted')])
            ->update($values);

        if ($written > 0) {
            $connection->forceFill($values)->syncOriginalAttributes(array_keys($values));
        }
    }
}
