<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\ReadOnlyRights;
use App\Domain\Odoo\ServerIdentity;
use App\Jobs\RefreshOdooCapabilities;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;

/**
 * The test of one Odoo account: whom it asks, what is kept of the answer, and what is read behind it.
 *
 * The page and the command line ask here. They used to ask differently and keep different things, and
 * neither kept what the setup guide waits for, so an account could answer every question of a test and
 * never be allowed its first synchronisation.
 */
final readonly class AccountCheck
{
    /** What is read behind a test is on its way for this long. After that it is said not to have come. */
    private const MINUTES_TO_READ = 15;

    public const READING = 'reading';

    public const UNFINISHED = 'unfinished';

    public const DONE = 'done';

    public function __construct(private ProviderFactory $providers) {}

    /**
     * Ask, and keep what was answered.
     *
     * @return array{ladder: CapabilityLadder, result: ?array<string, mixed>, demo: bool} the transcript is null where nobody was signed in
     */
    public function run(OdooConnection $connection): array
    {
        $provider = $this->providers->for($connection->towardsItsServer());
        $demo = $provider->isDemo();
        $ladder = CapabilityLadder::probe($provider)->withSynchronisation(self::hasSynchronised($connection));
        $result = $ladder->signedIn() ? $provider->testConnection() : null;
        $now = CarbonImmutable::now();

        $connection->forceFill([
            'health_state' => match (true) {
                $result === null => 'failing',
                $ladder->verified() => 'healthy',
                default => 'degraded',
            },
            'last_health_check_at' => $now,
            'last_error' => $result === null ? mb_substr((string) $ladder->said(), 0, 1000) : null,
            ...($result === null ? [] : ['consecutive_failures' => 0]),
        ]);

        if (! $demo) {
            $this->keep($connection, $ladder, $result, $now);
        }

        $connection->save();

        if (! $demo && $result !== null) {
            // Nothing is written when the server would not name its version: one that was not read is
            // not assumed, and one that is on record stays.
            ServerIdentity::record($connection, (array) ($result['version'] ?? []));
        }

        if (! $demo && $ladder->verified()) {
            RefreshOdooCapabilities::dispatch($connection->id, null, true);
        }

        return ['ladder' => $ladder, 'result' => $result, 'demo' => $demo];
    }

    /**
     * A server that did not answer at all has taken nothing back, so what it once showed stays on
     * record and the next synchronisation tries again. A refusal is an answer, and replaces it.
     *
     * @param  ?array<string, mixed>  $result
     */
    private function keep(OdooConnection $connection, CapabilityLadder $ladder, ?array $result, CarbonImmutable $now): void
    {
        if ($result !== null) {
            $connection->version_info = $result;
        }

        if ($ladder->stateOf(CapabilityLadder::REACHABLE) === CapabilityLadder::PASSED || $connection->capability_ladder === null) {
            $connection->capability_ladder = $ladder->toArray();
            $connection->capabilities_checked_at = $now;
        }
    }

    /**
     * What takes longer than anybody waits at a button: the companies, and what the Odoo user may do.
     *
     * The companies come first because the next step is to choose among them. An account that still
     * shows demo companies is left as it is until it goes live, or its owner would find the names of
     * real companies on demo figures.
     */
    public static function readBehind(OdooConnection $connection, OdooProvider $provider): void
    {
        // Every field map is read afresh: what the last one lacked may be what was put right since.
        CapabilityDiscovery::invalidate($connection);

        if ($connection->provider === 'json2' || ! Company::withoutGlobalScopes()->where('odoo_connection_id', $connection->id)->exists()) {
            (new SyncRunner($connection, $provider))->run('companies');
        }

        ReadOnlyRights::ask($provider)->keepOn($connection);
    }

    /** Where that reading is, or null where no test has started one. */
    public static function progress(OdooConnection $connection): ?string
    {
        $asked = $connection->capabilities_checked_at;

        if ($asked === null || ! CapabilityLadder::storedIsVerified($connection)) {
            return null;
        }

        $answered = $connection->server_capabilities['checked_at'] ?? null;

        return match (true) {
            $answered !== null && CarbonImmutable::parse($answered)->gte($asked->startOfSecond()) => self::DONE,
            $asked->gt(CarbonImmutable::now()->subMinutes(self::MINUTES_TO_READ)) => self::READING,
            default => self::UNFINISHED,
        };
    }

    /**
     * Forget what an account has shown, because it is about to speak to another server, with another
     * key or in another way. The mirror, the companies and the history stay.
     */
    public static function forget(OdooConnection $connection, bool $anotherServer = false): void
    {
        $connection->forceFill([
            'verified_at' => null,
            'capability_ladder' => null,
            'capabilities_checked_at' => null,
            'server_capabilities' => null,
            'health_state' => 'unknown',
            ...($anotherServer ? ['version_info' => null, 'server_series' => null, 'server_major' => null, 'server_detected_at' => null] : []),
        ]);

        // The field map was the old one's, and what a user may see of a record is that user's own.
        CapabilityDiscovery::invalidate($connection);
    }

    /** Whether anything has come across from this account: a job that wrote, and not one that merely ended. */
    private static function hasSynchronised(OdooConnection $connection): bool
    {
        return SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            // The list of companies is read by the test itself, and proves no synchronisation.
            ->whereRaw("coalesce(step_key, '') <> 'companies'")
            ->where('records_written', '>', 0)
            ->exists();
    }
}
