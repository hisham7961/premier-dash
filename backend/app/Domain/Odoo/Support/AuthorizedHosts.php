<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use App\Domain\Support\Redactor;
use App\Models\OdooAuthorizedHost;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * The hosts an owner has authorised from inside the product, for {@see HostGuard} to union with
 * the ones the deployment's environment names.
 *
 * ## Why this reads the database on every guard
 *
 * `HostGuard::fromConfig()` is built per request and the guard is asked before every outbound
 * call, so this is one small indexed read on a path that already does one per call for the
 * per-account approval. It is memoised for the life of the process, which on a web request is
 * the request and in a queue worker is the job: revoking a host takes effect on the next
 * request rather than the next deploy, which is what *"immediate revocation"* has to mean when
 * the alternative was editing a server environment variable and restarting.
 *
 * It is **not** put in the Laravel cache. A cached allowlist is an allowlist that outlives its
 * revocation, and the whole point of this table is that closing a destination is immediate.
 *
 * ## What a database failure means here
 *
 * It means this returns nothing, and the guard falls back to the environment's list alone. That
 * is the safe direction: this table only ever *adds* hosts, so losing it narrows what the server
 * may reach and never widens it. The alternative — letting the exception escape — would turn a
 * database blip into an unexplained failure on every Odoo call, and would not make anything
 * safer. It is logged, because a guard quietly consulting a shorter list than it believes it has
 * is worth knowing about.
 */
final class AuthorizedHosts
{
    /** @var list<string>|null */
    private static ?array $memo = null;

    /**
     * Every host authorised right now, lowercase, exact — no patterns.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        try {
            return self::$memo = OdooAuthorizedHost::query()
                ->live()
                ->orderBy('host')
                ->pluck('host')
                ->map(static fn (string $host): string => strtolower(trim($host)))
                ->values()
                ->all();
        } catch (QueryException $e) {
            // Through the redactor like every other logged exception: a database error can carry
            // the connection string that produced it, and `ReadOnlyGuaranteeTest` holds the rule.
            Log::warning('Could not read the authorised Odoo hosts; falling back to the environment list alone.', [
                'exception' => Redactor::string($e->getMessage()),
            ]);

            return self::$memo = [];
        }
    }

    /**
     * Forget what was read, so a change made in this process is seen by the next guard it builds.
     *
     * Called by whatever writes the table, and by tests. Without it, authorising a host and then
     * testing the connection in the same request would consult the list as it stood before the
     * write — which is exactly the sequence the guided setup flow performs.
     */
    public static function forget(): void
    {
        self::$memo = null;
    }

    /**
     * A host as this table stores it: lowercase, no scheme, no port, no brackets, no trailing dot.
     *
     * Normalising on the way in is what stops `Example.COM.` and `example.com` being two rows, of
     * which somebody revokes one and believes the destination closed.
     */
    public static function normalize(string $host): string
    {
        $host = trim($host);

        // A whole URL is a common thing to paste into a field that wants a host.
        if (str_contains($host, '://')) {
            $host = (string) (parse_url($host, PHP_URL_HOST) ?? '');
        }

        $host = strtolower(trim($host, " \t\n\r\0\x0B[]."));

        // A port written on the end names no different host, and the port is `HostGuard`'s
        // question rather than this table's.
        if (preg_match('/^(.*):\d+$/', $host, $found) === 1 && ! str_contains($found[1], ':')) {
            $host = $found[1];
        }

        return $host;
    }
}
