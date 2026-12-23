<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\CircuitOpenException;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooTransportException;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * Which protocols a server actually answers — V4's P2.
 *
 * The owner asked for *"automatic Odoo version and capability detection by default"* alongside a
 * manual choice. This is the automatic half: it asks the server, in order, and reports what
 * answered rather than what the hostname or the version string suggests.
 *
 * ## Why asking beats inferring
 *
 * The version would be enough if deployments were tidy. They are not: a proxy can expose
 * `/xmlrpc/2/` and not `/jsonrpc`, an Odoo.sh branch can sit behind a gateway that rewrites paths,
 * and a database on a shared server can answer every path with a database selector. §10's own
 * instruction applies here as much as to modules — *"do not assume an edition or hosting choice
 * determines actual installed modules"* — and the same reasoning makes a version a poor proxy for
 * an endpoint.
 *
 * So the probe is a real call per protocol, through the real client, with every guard in place.
 * What it records is what answered. The version is asked first, because the server says it to anybody,
 * and it is used for one thing only: a protocol that release does not have is not asked for.
 *
 * ## Every protocol gets an answer
 *
 * The two older ones sign in with a login and the name of the database, and an account set up for JSON-2
 * has neither. Such a one is not asked, and what it lacks is the answer: that is what somebody can act on.
 *
 * ## It never changes a manual choice
 *
 * An account whose `protocol_mode` is manual keeps the protocol its owner chose. Detection still
 * runs and still records `detected_protocol`, because an owner who has pinned XML-RPC against a
 * server that has since learned JSON-2 should be able to see that — but seeing it and being moved
 * onto it are different things, and the second is theirs to decide.
 *
 * ## It never marks anything verified
 *
 * *"Manual selection must not bypass actual compatibility, authentication or security
 * verification."* A protocol answering is not a connection working: the capability ladder still
 * has to pass, and this probe writes no health state, no `verified_at` and no capability.
 */
final class ProtocolProbe
{
    /** It let this account read. */
    public const ANSWERS = 'answers';

    /** It was asked, and nothing was read. `reason` is the name of the refusal. */
    public const REFUSES = 'refuses';

    /** Nothing was sent. The account lacks what is in `missing`, or its address answers nobody. */
    public const NOT_ASKED = 'not_asked';

    /** This release does not have it. */
    public const NOT_THERE = 'not_there';

    /** Somebody waits at a button. A server that takes longer than this for a count has not answered. */
    private const SECONDS = 15;

    public function __construct(private readonly ProviderFactory $providers) {}

    /**
     * Ask this account's server which release it is and which protocols it answers.
     *
     * @return array{
     *     detected: ?string,
     *     version: array<string, mixed>,
     *     answers: list<array{protocol: string, state: string, reason: ?string, missing: list<string>, series: ?string}>,
     *     probed_at: string
     * }
     */
    public function probe(OdooConnection $connection): array
    {
        $version = $this->asking($connection, $connection->protocol ?? OdooProtocol::DEFAULT)->version();
        // What the server says of itself comes before what anybody typed or once read.
        $series = ServerIdentity::readSeries($version)['series'] ?? $connection->configured_series ?? $connection->server_series;

        $answers = [];
        $detected = null;
        $nobodyThere = false;

        foreach (OdooProtocol::ALL as $protocol) {
            $missing = self::missingFor($protocol, $connection);

            [$state, $reason] = match (true) {
                ! OdooProtocol::existsIn($protocol, $series) => [self::NOT_THERE, null],
                $nobodyThere || $missing !== [] => [self::NOT_ASKED, null],
                default => $this->ask($connection, $protocol, $nobodyThere),
            };

            $detected ??= $state === self::ANSWERS ? $protocol : null;
            $answers[] = [
                'protocol' => $protocol,
                'state' => $state,
                'reason' => $reason,
                'missing' => $state === self::NOT_ASKED ? $missing : [],
                'series' => $state === self::NOT_THERE ? $series : null,
            ];
        }

        return [
            'detected' => $detected,
            'version' => $version,
            'answers' => $answers,
            'probed_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }

    /**
     * Probe, and move an automatic account onto what answered.
     *
     * A manual account keeps its choice and still learns what was detected. Nothing here writes a
     * health state or a capability: a protocol answering is not a connection working, and the
     * ladder is what says the second.
     *
     * @return array{detected: ?string, version: array<string, mixed>, answers: list<array{protocol: string, state: string, reason: ?string, missing: list<string>, series: ?string}>, probed_at: string, switched: bool}
     */
    public function refresh(OdooConnection $connection): array
    {
        $result = $this->probe($connection);

        $switched = $connection->protocol_mode === OdooProtocol::AUTOMATIC
            && $result['detected'] !== null
            && $result['detected'] !== $connection->protocol;

        $connection->forceFill([
            'detected_protocol' => $result['detected'],
            'protocol_detected_at' => CarbonImmutable::now(),
            'protocol_answers' => $result['answers'],
            ...($switched ? ['protocol' => $result['detected']] : []),
        ])->save();

        // Beside what was typed and never over it. Nothing is written where it was not said.
        ServerIdentity::record($connection, $result['version']);

        return [...$result, 'switched' => $switched];
    }

    /**
     * The lightest authenticated read there is. Not the version, which every server says to anybody: one
     * that would refuse every real call would have its protocol reported as working.
     *
     * @return array{0: string, 1: ?string} the state, and the name of the refusal
     */
    private function ask(OdooConnection $connection, string $protocol, bool &$nobodyThere): array
    {
        try {
            $this->asking($connection, $protocol)->searchCount('res.company', []);

            return [self::ANSWERS, null];
        } catch (OdooException $e) {
            // It is the same address for every protocol, so the next one would wait for the same silence.
            $nobodyThere = $e instanceof OdooTransportException
                || $e instanceof UnsafeOdooHostException
                || $e instanceof CircuitOpenException;

            // The name and not the message: this is kept and shown, and the words belong to the name.
            return [self::REFUSES, $e->kind()];
        }
    }

    /**
     * This account's own server in one protocol, asked once.
     *
     * A copy that is never saved, so that the account speaks what it spoke if this stops halfway. The
     * server and never the demo dataset, which answers whatever protocol it is asked in.
     */
    private function asking(OdooConnection $connection, string $protocol): OdooProvider
    {
        $candidate = clone $connection;
        $candidate->protocol = $protocol;
        $candidate->provider = 'json2';
        $candidate->max_retries = 0;
        $candidate->timeout_seconds = min($connection->timeout_seconds ?? self::SECONDS, self::SECONDS);

        return $this->providers->for($candidate);
    }

    /** @return list<string> what this protocol signs in with and the account does not have */
    private static function missingFor(string $protocol, OdooConnection $connection): array
    {
        return array_values(array_filter(
            OdooProtocol::requires($protocol),
            static fn (string $field): bool => $field === 'api_key' ? ! $connection->hasApiKey() : blank($connection->getAttribute($field)),
        ));
    }
}
