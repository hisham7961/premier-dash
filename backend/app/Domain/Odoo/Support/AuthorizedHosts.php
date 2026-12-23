<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use App\Domain\Support\Redactor;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooAuthorizedHostPort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Which hosts this installation may reach, on which ports, and who said so.
 *
 * Two lists, and {@see HostGuard} asks both: the names somebody authorised on the page, kept in
 * `odoo_authorized_hosts`, and the names in the server's own settings, `ODOO_ALLOWED_HOSTS`.
 *
 * The same for ports. Those in `ODOO_ALLOWED_PORTS` are open for every host, 443 as shipped. Any other is
 * allowed on the page for one host, and is then open for that host and for no other.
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
    /** Where https answers unless an address says otherwise. */
    public const USUAL_PORT = 443;

    /**
     * Ports of mail, remote sign-in, databases of names and the like, which no browser opens either.
     *
     * Odoo is a website, so it is on none of them, and a request sent there reaches something that was
     * never meant. The list is the one browsers go by: the Fetch standard, 2.9, port blocking.
     *
     * @var list<int>
     */
    private const PORTS_OF_OTHER_SERVICES = [
        0, 1, 7, 9, 11, 13, 15, 17, 19, 20, 21, 22, 23, 25, 37, 42, 43, 53, 69, 77, 79, 87, 95, 101, 102, 103, 104, 109, 110, 111,
        113, 115, 117, 119, 123, 135, 137, 139, 143, 161, 179, 389, 427, 465, 512, 513, 514, 515, 526, 530, 531, 532, 540, 548,
        554, 556, 563, 587, 601, 636, 989, 990, 993, 995, 1719, 1720, 1723, 2049, 3659, 4045, 4190, 5060, 5061, 6000, 6566,
        6665, 6666, 6667, 6668, 6669, 6679, 6697, 10080,
    ];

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
     * The ports the server's own settings open for every host.
     *
     * @return list<int>
     */
    public static function portsOnTheServer(): array
    {
        return array_values(array_map(intval(...), (array) config('odoo.allowed_ports', [self::USUAL_PORT])));
    }

    /**
     * The ports somebody allowed with this host, and nobody has withdrawn.
     *
     * Empty where the host itself is not authorised here by name: its ports go with it.
     *
     * @return list<int>
     */
    public static function portsOf(string $host): array
    {
        try {
            return OdooAuthorizedHostPort::query()
                ->live()
                ->whereHas('host', static fn (Builder $its) => $its->live()->where('origin', OdooAuthorizedHost::BY_A_PERSON)->where('host', $host))
                ->orderBy('port')
                ->pluck('port')
                ->map(intval(...))
                ->all();
        } catch (QueryException $e) {
            Log::warning('Could not read the ports allowed with an Odoo host; going by the server\'s own list alone.', [
                'exception' => Redactor::string($e->getMessage()),
            ]);

            return [];
        }
    }

    /** Whether a request may go to this port of this host, by the server's settings or by what somebody allowed. */
    public static function allowsPort(string $host, int $port): bool
    {
        return in_array($port, self::portsOnTheServer(), true) || in_array($port, self::portsOf($host), true);
    }

    /** Whether nothing that opens in a browser can be there, so that allowing it could only reach something else. */
    public static function belongsToAnotherService(int $port): bool
    {
        return in_array($port, self::PORTS_OF_OTHER_SERVICES, true);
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
     * Who says yes to the host of an account and to its port, for whoever looks at that account.
     *
     * @return array{allowed: bool, by: ?string, authorized_by: ?string, authorized_at: ?string, message: string, message_ar: string}
     */
    public static function describe(string $host, int $port = self::USUAL_PORT): array
    {
        $by = self::saidBy($host);
        $portIsShut = $by !== null && ! self::allowsPort($host, $port);
        $row = $by === OdooAuthorizedHost::BY_A_PERSON
            ? OdooAuthorizedHost::query()->with('authorizer:id,name')->live()->where('host', $host)->first()
            : null;
        $name = $row?->authorizer?->name;
        $sentence = 'odoo.installation_allows.'.match (true) {
            $portIsShut => 'not_this_port',
            $by === OdooAuthorizedHost::BY_A_PERSON && $name === null => 'person_unnamed',
            default => $by ?? 'nobody',
        };

        return [
            'allowed' => $by !== null && ! $portIsShut,
            'by' => $by,
            'authorized_by' => $name,
            'authorized_at' => $row?->authorized_at?->toIso8601String(),
            'message' => (string) trans($sentence, ['name' => $name, 'port' => $port], 'en'),
            'message_ar' => (string) trans($sentence, ['name' => $name, 'port' => $port], 'ar'),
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

        // A whole address is a common thing to paste into a field that wants a host, and browsers leave
        // its https:// out when it is copied.
        $host = str_contains($host, '://')
            ? (string) (parse_url($host, PHP_URL_HOST) ?? '')
            : explode('/', $host, 2)[0];

        $host = strtolower(trim($host, " \t\n\r\0\x0B[]."));

        // A port written on the end names no different host. {@see self::portIn()} reads it.
        if (preg_match('/^(.*):\d+$/', $host, $found) === 1 && ! str_contains($found[1], ':')) {
            $host = rtrim($found[1], '.');
        }

        return $host;
    }

    /** The port that stands in what somebody typed or pasted for a host, as it stands there; null where none does. */
    public static function portIn(string $typed): ?int
    {
        // Not `parse_url`, which answers nothing at all for a port above 65535: that one would then be
        // dropped without a word, and the host authorised as though none had been written.
        return preg_match('~^(?:[a-z][a-z0-9+.-]*://)?(?:[^/?#@]*@)?(?:\[[^\]]*\]|[^/?#:]*):(\d+)(?:[/?#]|$)~i', trim($typed), $found) === 1
            ? (int) $found[1]
            : null;
    }
}
