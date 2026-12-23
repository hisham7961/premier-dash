<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use App\Domain\Support\Redactor;
use App\Models\OdooAuthorizedHost;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Which hosts this installation may reach, and who said so.
 *
 * Two lists, and {@see HostGuard} asks both: the names somebody authorised on the page, kept in
 * `odoo_authorized_hosts`, and the names in the server's own settings, `ODOO_ALLOWED_HOSTS`.
 *
 * ## Why nothing of it is remembered
 *
 * The guard asks before every request, and the answer may have changed since the last one. A
 * synchronisation worker runs for weeks. As long as this kept what it had read for the life of the
 * process, a host somebody withdrew went on being read, and an account whose host had just been
 * authorised stood still until the workers were started again. It is one small indexed read beside
 * the one per request that the approval of the account already takes.
 *
 * ## What a database failure means here
 *
 * It means that the page's list is empty for this one question, and the guard falls back to the
 * server's list alone. That is the safe direction: the table only ever *adds* hosts, so losing it
 * narrows what the server may reach and never widens it. It is logged, because a guard quietly
 * consulting a shorter list than it believes it has is worth knowing about.
 */
final class AuthorizedHosts
{
    /**
     * Every host somebody authorised by name and nobody has withdrawn, lowercase, exact, no patterns.
     *
     * A host that was carried over from the server's own list is not in it: the server's list still
     * decides about that one, and taking it out there has to close it.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        try {
            return OdooAuthorizedHost::query()
                ->live()
                ->where('origin', OdooAuthorizedHost::BY_A_PERSON)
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

            return [];
        }
    }

    /**
     * The names in the server's own settings, as they stand there: exact ones, and `*.suffix` patterns.
     *
     * @return list<string>
     */
    public static function onTheServer(): array
    {
        return array_values(array_filter(array_map(
            static fn (mixed $host): string => strtolower(trim((string) $host)),
            (array) config('odoo.allowed_hosts', []),
        )));
    }

    /**
     * Whether one of these names, or one of these patterns, is this host.
     *
     * @param  array<int, string>  $list
     */
    public static function names(array $list, string $host): bool
    {
        foreach ($list as $pattern) {
            $pattern = strtolower(trim($pattern));

            if ($pattern !== '' && $pattern === $host) {
                return true;
            }

            if (str_starts_with($pattern, '*.')) {
                $suffix = substr($pattern, 1); // ".example.com"

                if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Who says that this installation may reach the host: somebody by name, the server's own list, or nobody. */
    public static function saidBy(string $host): ?string
    {
        return match (true) {
            $host === '' => null,
            in_array($host, self::all(), true) => OdooAuthorizedHost::BY_A_PERSON,
            self::names(self::onTheServer(), $host) => OdooAuthorizedHost::BY_THE_SERVER,
            default => null,
        };
    }

    /**
     * Who says yes to the host of an account, for whoever looks at that account.
     *
     * @return array{allowed: bool, by: ?string, authorized_by: ?string, authorized_at: ?string, message: string, message_ar: string}
     */
    public static function describe(string $host): array
    {
        $by = self::saidBy($host);
        $row = $by === OdooAuthorizedHost::BY_A_PERSON
            ? OdooAuthorizedHost::query()->with('authorizer:id,name')->live()->where('host', $host)->first()
            : null;
        $name = $row?->authorizer?->name;
        $sentence = 'odoo.installation_allows.'.($by ?? 'nobody').($by === OdooAuthorizedHost::BY_A_PERSON && $name === null ? '_unnamed' : '');

        return [
            'allowed' => $by !== null,
            'by' => $by,
            'authorized_by' => $name,
            'authorized_at' => $row?->authorized_at?->toIso8601String(),
            'message' => (string) trans($sentence, ['name' => $name], 'en'),
            'message_ar' => (string) trans($sentence, ['name' => $name], 'ar'),
        ];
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
