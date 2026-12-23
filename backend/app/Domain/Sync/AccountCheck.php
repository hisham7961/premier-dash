<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\ProtocolProbe;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\ReadOnlyRights;
use App\Domain\Odoo\ServerIdentity;
use App\Domain\Support\Redactor;
use App\Jobs\RefreshOdooCapabilities;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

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

    public function __construct(private ProviderFactory $providers, private ProtocolProbe $protocols) {}

    /**
     * Ask, and keep what was answered.
     *
     * @return array{ladder: CapabilityLadder, result: ?array<string, mixed>, demo: bool, moved_from: ?string} the transcript is null where nobody was signed in, and the last one is the protocol the account spoke before, where this moved it
     */
    public function run(OdooConnection $connection): array
    {
        $provider = $this->providers->for($connection->towardsItsServer());
        $demo = $provider->isDemo();
        $ladder = CapabilityLadder::probe($provider);
        $movedFrom = $demo ? null : $this->movedFrom($connection, $ladder);

        if ($movedFrom !== null) {
            $provider = $this->providers->for($connection->towardsItsServer());
            $ladder = CapabilityLadder::probe($provider);
        }

        $ladder = $ladder->withSynchronisation(self::hasSynchronised($connection));
        $result = $ladder->signedIn() ? $provider->testConnection() : null;
        $now = CarbonImmutable::now();

        // The demonstration data answers for no server, so an account it answered for was not asked.
        $connection->forceFill($demo ? AccountHealth::NOT_ASKED : [
            'health_state' => match (true) {
                $result === null => AccountHealth::FAILING,
                $ladder->verified() => AccountHealth::HEALTHY,
                default => AccountHealth::DEGRADED,
            },
            'last_health_check_at' => $now,
            'last_error' => $result === null ? mb_substr((string) $ladder->said(), 0, 1000) : null,
            'last_error_code' => $result === null ? $ladder->category() : null,
            ...($result === null ? [] : ['consecutive_failures' => 0]),
        ]);

        if (! $demo) {
            $this->keep($connection, $ladder, $result, $now);
        }

        $connection->save();

        if (! $demo && self::somethingAnswered($ladder)) {
            // It is said before anybody signs in, so an account that was not let in learns it as well: an
            // older Odoo asked in the newest protocol is told from a wrong address by just this. Nothing
            // is written where no version was read, and one that is on record stays.
            ServerIdentity::record($connection, $provider->version());
        }

        if (! $demo && $ladder->verified()) {
            RefreshOdooCapabilities::dispatch($connection->id, null, true);
        }

        return ['ladder' => $ladder, 'result' => $result, 'demo' => $demo, 'moved_from' => $movedFrom];
    }

    /**
     * An account in automatic mode is read in what its server has. Where the protocol it was asked in is
     * not there, the others are asked, and it moves to the first that lets it in. Where none does, what
     * each of them lacks is on record for whoever looks next.
     *
     * @return ?string the protocol it spoke until now, or null where it stays
     */
    private function movedFrom(OdooConnection $connection, CapabilityLadder $ladder): ?string
    {
        if ($ladder->category() !== 'protocol_not_there' || $connection->protocol_mode !== OdooProtocol::AUTOMATIC) {
            return null;
        }

        $was = (string) $connection->protocol;

        if (! $this->protocols->refresh($connection)['switched']) {
            return null;
        }

        self::forget($connection, onlyTheProtocol: true);
        Log::channel('odoo')->info('account.moved_to_another_protocol', [
            'connection_id' => $connection->id, 'from' => $was, 'to' => $connection->protocol,
        ]);

        return $was;
    }

    /** Whether there is a server at the address, whatever it said: also one that did not know the question. */
    private static function somethingAnswered(CapabilityLadder $ladder): bool
    {
        return $ladder->stateOf(CapabilityLadder::REACHABLE) === CapabilityLadder::PASSED
            || $ladder->category() === 'endpoint_missing';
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

        $answered = $ladder->stateOf(CapabilityLadder::REACHABLE) === CapabilityLadder::PASSED;

        if ($answered || $connection->capability_ladder === null) {
            $connection->capability_ladder = $ladder->toArray();
            $connection->capabilities_checked_at = $now;
        }

        // Somebody has to put this right, and until then the account is read no further than a new one.
        if ($answered && $result === null && SyncFailure::isPermanent($ladder->category())) {
            $connection->carried_over_at = null;
        }
    }

    /**
     * Ask an account that was being read before an upgrade what a new one answers before it is read.
     *
     * The cycle that is about to read it does this, so nobody has to press anything after an upgrade.
     * What cannot be asked today is asked again with a later cycle, and until then the account is read
     * as it was. Once its server has said what its user may do there is nothing left to ask.
     *
     * @return bool whether it was asked just now
     */
    public function askAfterAnUpgrade(OdooConnection $connection): bool
    {
        // One question in a quarter of an hour, also where the server does not answer: the cycle comes
        // by every minute.
        if ($connection->carried_over_at === null
            || self::progress($connection) === self::DONE
            || ! Cache::add('odoo:asked-after-an-upgrade:'.$connection->id, true, CarbonImmutable::now()->addMinutes(self::MINUTES_TO_READ))) {
            return false;
        }

        try {
            $this->run($connection);
        } catch (Throwable $e) {
            // That it could not be asked is no reason to stop reading it.
            Log::channel('odoo')->warning('account.not_asked_after_an_upgrade', [
                'connection_id' => $connection->id,
                'error' => Redactor::string($e->getMessage()),
            ]);

            return false;
        }

        return true;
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
     *
     * Where only the protocol is another one, what each protocol answered was answered to this very
     * account and stays.
     */
    public static function forget(OdooConnection $connection, bool $anotherServer = false, bool $onlyTheProtocol = false): void
    {
        $connection->forceFill([
            'verified_at' => null,
            'capability_ladder' => null,
            'capabilities_checked_at' => null,
            'server_capabilities' => null,
            // What was read before an upgrade was read with what has just been changed.
            'carried_over_at' => null,
            ...AccountHealth::NOT_ASKED,
            ...($onlyTheProtocol ? [] : ['protocol_answers' => null]),
            ...($anotherServer ? [
                'version_info' => null, 'server_series' => null, 'server_major' => null, 'server_detected_at' => null,
                'detected_protocol' => null, 'protocol_detected_at' => null,
            ] : []),
        ]);

        // The field map was the old one's, and what a user may see of a record is that user's own.
        CapabilityDiscovery::invalidate($connection);

        // So was the pause: whatever went wrong until now went wrong with what has just been changed.
        CircuitBreaker::of($connection)->reset();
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
