<?php

declare(strict_types=1);

namespace App\Domain\Odoo\PrivateNetwork;

use App\Domain\Support\PublicAddress;

/**
 * Whether this installation may be asked for an Odoo inside a private network at all, and where.
 *
 * Both halves stand in the server's own file and nowhere else: a switch, off as shipped, and the ranges
 * such an address may lie in. Nobody can turn it on from a page, so an account that was taken over cannot
 * open the network behind this server.
 */
final class PrivateNetwork
{
    /** The names of the two settings, for whoever has to write them. */
    public const SETTINGS = ['ODOO_PRIVATE_NETWORK', 'ODOO_PRIVATE_RANGES'];

    /** At most 256 addresses: a range says where one server stands, and names no network. */
    private const NARROWEST_ALLOWED = [4 => 24, 6 => 120];

    /** What a company's own network is numbered from. Everything else that is not public is something else. */
    private const OWN_NETWORKS = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', 'fc00::/7'];

    public static function isSwitchedOn(): bool
    {
        return config('odoo.private_network.enabled') === true && self::ranges() !== [];
    }

    /** @return list<string> the ranges that count */
    public static function ranges(): array
    {
        return array_values(array_filter(self::named(), static fn (string $range): bool => self::whatIsWrongWith($range) === null));
    }

    /**
     * The ranges somebody wrote that do not count, and why, so that the page can say so.
     *
     * @return list<array{range: string, why: string}>
     */
    public static function refusedRanges(): array
    {
        $refused = [];

        foreach (self::named() as $range) {
            if (($why = self::whatIsWrongWith($range)) !== null) {
                $refused[] = ['range' => $range, 'why' => $why];
            }
        }

        return $refused;
    }

    public static function covers(string $address): bool
    {
        return array_any(self::ranges(), static fn (string $range): bool => PublicAddress::isWithin($address, $range));
    }

    /** Whether the server's file names this one address and not only a range it lies in. */
    public static function namesAlone(string $address): bool
    {
        return array_any(self::ranges(), static fn (string $range): bool => in_array(self::length($range), [32, 128], true)
            && PublicAddress::plain(explode('/', $range)[0]) === $address
            && self::length($range) === (str_contains($address, ':') ? 128 : 32));
    }

    /** Whether an address is numbered as a company's own network is. */
    public static function isOfACompany(string $address): bool
    {
        return array_any(self::OWN_NETWORKS, static fn (string $range): bool => PublicAddress::isWithin($address, $range));
    }

    /** @return list<string> */
    private static function named(): array
    {
        return array_values((array) config('odoo.private_network.ranges', []));
    }

    private static function whatIsWrongWith(string $range): ?string
    {
        $first = explode('/', $range)[0];
        $length = self::length($range);
        $isV6 = str_contains($first, ':');

        return match (true) {
            $length === null || PublicAddress::plain($first) !== $first || $length > ($isV6 ? 128 : 32) => 'not_a_range',
            $length < self::NARROWEST_ALLOWED[$isV6 ? 6 : 4] => 'too_wide',
            ! self::isOfACompany($first) => 'not_a_private_range',
            array_any(NeverReached::METADATA, static fn (string $one): bool => PublicAddress::isWithin($one, $range)) => 'holds_what_is_never_reached',
            default => null,
        };
    }

    private static function length(string $range): ?int
    {
        $length = explode('/', $range, 2)[1] ?? '';

        return ctype_digit($length) ? (int) $length : null;
    }
}
