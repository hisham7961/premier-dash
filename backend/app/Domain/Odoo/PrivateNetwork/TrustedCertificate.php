<?php

declare(strict_types=1);

namespace App\Domain\Odoo\PrivateNetwork;

use App\Models\OdooPrivateDestination;
use Carbon\CarbonImmutable;

/**
 * The certificate an Odoo inside a private network is known by, where no public authority vouches for it.
 *
 * Either an authority of the company's own, or the certificate of the server itself. The second is a pin:
 * no other certificate is accepted for that address. Both are used for one destination and never for
 * another connection, and the name is checked against the certificate in either case. There is no way to
 * go without one.
 */
final class TrustedCertificate
{
    private const BLOCK = '/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/';

    private const MOST = 5;

    /**
     * What somebody pasted, read: the certificates alone, and which of the two they are.
     *
     * @return array{0: string|null, 1: string|null, 2: string|null} the certificates, their kind, and what stands against them
     */
    public static function read(string $pasted, string $host): array
    {
        if (str_contains($pasted, 'PRIVATE KEY')) {
            return [null, null, 'certificate_is_a_private_key'];
        }

        preg_match_all(self::BLOCK, $pasted, $found);
        $blocks = array_map(static fn (string $block): string => str_replace("\r", '', $block), $found[0]);
        $read = array_map(static fn (string $block): array|false => @openssl_x509_parse($block), $blocks);

        if ($blocks === [] || count($blocks) > self::MOST || in_array(false, $read, true)) {
            return [null, null, 'certificate_is_unreadable'];
        }

        if (array_any($read, static fn (array $one): bool => (int) $one['validTo_time_t'] < time())) {
            return [null, null, 'certificate_has_ended'];
        }

        $isAuthority = static fn (array $one): bool => str_contains((string) ($one['extensions']['basicConstraints'] ?? ''), 'CA:TRUE');
        $whole = implode("\n", $blocks)."\n";

        if (array_all($read, $isAuthority)) {
            return [$whole, OdooPrivateDestination::AUTHORITY, null];
        }

        // One server, one certificate. A chain would trust whatever else its authority signs.
        if (count($blocks) > 1) {
            return [null, null, 'certificate_is_a_chain'];
        }

        return self::names($read[0], $host)
            ? [$whole, OdooPrivateDestination::SERVER, null]
            : [null, null, 'certificate_names_another_host'];
    }

    /**
     * What the HTTP client checks the server's certificate against: a file of this destination's own, or
     * `true` for the authorities every browser knows.
     */
    public static function checkedAgainst(OdooPrivateDestination $destination): string|true
    {
        if ($destination->certificate === null) {
            return true;
        }

        $folder = storage_path('app/odoo-certificates');
        $file = $folder.'/'.hash('sha256', $destination->certificate).'.pem';

        // Written again where it is not what is on record. Without the file no connection is made.
        if (! is_file($file) || file_get_contents($file) !== $destination->certificate) {
            if (! is_dir($folder)) {
                @mkdir($folder, 0700, true);
            }

            $new = $file.'.'.bin2hex(random_bytes(4));
            file_put_contents($new, $destination->certificate);
            rename($new, $file);
        }

        return $file;
    }

    /**
     * The certificate the server showed in a connection that was made.
     *
     * @param  array<string, mixed>  $stats  the client's own account of the connection
     * @return array{sha256: string|null, until: CarbonImmutable|null}
     */
    public static function shownIn(array $stats): array
    {
        $shown = $stats['certinfo'][0] ?? null;
        $pem = is_array($shown) && is_string($shown['Cert'] ?? null) ? $shown['Cert'] : null;
        $read = $pem === null ? false : @openssl_x509_parse($pem);

        return [
            'sha256' => $pem === null ? null : (openssl_x509_fingerprint($pem, 'sha256') ?: null),
            'until' => is_array($read) ? CarbonImmutable::createFromTimestampUTC((int) $read['validTo_time_t']) : null,
        ];
    }

    /** @param array<string, mixed> $certificate */
    private static function names(array $certificate, string $host): bool
    {
        preg_match_all('/DNS:([^,\s]+)/', (string) ($certificate['extensions']['subjectAltName'] ?? ''), $named);

        return array_any($named[1], static function (string $name) use ($host): bool {
            $name = strtolower($name);

            return $name === $host || (str_starts_with($name, '*.') && explode('.', $host, 2)[1] === substr($name, 2));
        });
    }
}
