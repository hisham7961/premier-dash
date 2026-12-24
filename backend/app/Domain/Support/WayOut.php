<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Illuminate\Container\Container;
use InvalidArgumentException;

/**
 * The operator's own way to the internet, for a server that has none of its own.
 *
 * Off unless the server's file names it (`OUTGOING_PROXY`), and then used alike by everything that goes
 * out to a judged address: Odoo, official sources, monitoring, push and sign-in. What the environment
 * names for other programs, as `HTTPS_PROXY`, is not looked at.
 *
 * It is asked for a tunnel to the judged address and never for the name, so that it cannot look the name
 * up for itself and arrive somewhere nobody judged. The name goes through the tunnel, and the certificate
 * is checked against it. An address inside the operator's own network is reached without it.
 */
final class WayOut
{
    private const WRITTEN = '~^(?:https?|socks5)://(?:[^\s/@]+@)?(?:[a-z0-9.-]+|\[[0-9a-f:]+\]):\d{1,5}/?$~iD';

    /**
     * What to go through to these addresses. An empty text is straight there, whatever the environment says.
     *
     * @param  list<string>  $addresses  as they were judged
     * @param  string|null  $own  a way the operator named for one kind of work alone, in place of the one for all
     */
    public static function to(array $addresses, ?string $own = null): string
    {
        $proxy = self::named($own);

        return $proxy === null || array_any($addresses, static fn (string $one): bool => ! PublicAddress::is($one)) ? '' : $proxy;
    }

    private static function named(?string $own): ?string
    {
        $app = Container::getInstance();
        $said = $own ?? trim((string) ($app->bound('config') ? $app->make('config')->get('services.way_out.proxy') : ''));

        if ($said === '') {
            return null;
        }

        // Going straight out instead would be what the operator wanted to rule out.
        return preg_match(self::WRITTEN, $said) === 1 ? $said
            : throw new InvalidArgumentException(($own === null ? 'OUTGOING_PROXY' : 'The way out of its own').' has to be written as http://host:port, https://host:port or socks5://host:port.');
    }
}
