<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Exceptions\OdooException;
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
 * What it records is what answered.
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
    public function __construct(private readonly ProviderFactory $providers) {}

    /**
     * Ask this account's server which protocols it answers.
     *
     * @return array{
     *     detected: ?string,
     *     answers: array<string, array{ok: bool, reason: ?string}>,
     *     probed_at: string
     * }
     */
    public function probe(OdooConnection $connection): array
    {
        $answers = [];
        $detected = null;

        foreach (OdooProtocol::candidatesFor($connection->configured_series ?? $connection->server_series) as $protocol) {
            /*
             * A clone per protocol, so the probe does not leave the account speaking something
             * nobody chose if it throws halfway. `replicate()` would drop the key; this is the
             * same row with one attribute set in memory and never saved.
             */
            $candidate = clone $connection;
            $candidate->protocol = $protocol;
            // The server and never the demo dataset, which answers whatever protocol it is asked in.
            // Without a key nothing is sent, and the answer is that there is none.
            $candidate->provider = 'json2';

            try {
                /*
                 * The lightest authenticated read there is. Not `version()`: on JSON-RPC and
                 * XML-RPC the version lives on the `common` service and answers *without*
                 * authenticating, so a server that would refuse every real call would report its
                 * protocol as working. A count of companies goes through the whole path.
                 */
                $this->providers->for($candidate)->searchCount('res.company', []);

                $answers[$protocol] = ['ok' => true, 'reason' => null];
                $detected ??= $protocol;
            } catch (OdooException $e) {
                // The category, not the message: a probe's record is read on a screen and written
                // to a log, and the sentence belongs to whatever reports the failure properly.
                $answers[$protocol] = ['ok' => false, 'reason' => $e->errorCode];
            }
        }

        return [
            'detected' => $detected,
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
     * @return array{detected: ?string, answers: array<string, array{ok: bool, reason: ?string}>, probed_at: string, switched: bool}
     */
    public function refresh(OdooConnection $connection): array
    {
        $result = $this->probe($connection);

        $switched = false;

        $connection->detected_protocol = $result['detected'];
        $connection->protocol_detected_at = CarbonImmutable::now();

        if ($connection->protocol_mode === OdooProtocol::AUTOMATIC
            && $result['detected'] !== null
            && $result['detected'] !== $connection->protocol) {
            $connection->protocol = $result['detected'];
            $switched = true;
        }

        $connection->save();

        return [...$result, 'switched' => $switched];
    }
}
