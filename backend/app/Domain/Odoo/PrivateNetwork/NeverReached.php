<?php

declare(strict_types=1);

namespace App\Domain\Odoo\PrivateNetwork;

use App\Domain\Support\HostNames;
use App\Domain\Support\PublicAddress;
use Closure;

/**
 * What no approval opens, whoever gave it: this machine, what tells a cloud server its secrets, and the
 * services this platform itself stands on.
 *
 * Asked when somebody asks for an address, and again before every request, because a container that is
 * started anew may stand where another one did.
 */
final class NeverReached
{
    /** Where a cloud answers its own servers about themselves, in the ranges a company numbers from. */
    public const METADATA = ['100.100.100.200', 'fd00:ec2::254', 'fd20:ce::254'];

    /**
     * Ports of databases, queues, remote administration and the control of machines, beside those no
     * browser opens. An Odoo is a website, and is on none of them.
     */
    private const MANAGEMENT_PORTS = [
        22, 23, 111, 135, 161, 445, 623, 902, 1433, 1521, 2049, 2181, 2375, 2376, 2377, 2379, 2380, 3000, 3260, 3306, 3310, 3389, 4000,
        4243, 5000, 5432, 5601, 5672, 5900, 5985, 5986, 6379, 6443, 8006, 8086, 8200, 8291, 8500, 9000, 9042, 9090, 9092, 9100, 9200, 9300,
        9443, 10000, 10250, 10255, 11211, 15672, 27017,
    ];

    private const SECONDS_KEPT = 60;

    /** @var array{until: int, addresses: list<string>}|null */
    private ?array $services = null;

    /**
     * @param  Closure(): list<string>  $hosts  the names of the services this platform stands on
     * @param  Closure(): list<array{address: string, bits: int}>  $interfaces  this machine's own addresses
     */
    public function __construct(
        private readonly HostNames $names,
        private readonly Closure $hosts,
        private readonly Closure $interfaces,
    ) {}

    /** Why an address is never reached, or null. */
    public function why(string $address): ?string
    {
        $plain = PublicAddress::plain($address);

        if ($plain === null || ! PrivateNetwork::isOfACompany($plain)) {
            return 'not_of_a_company';
        }

        if (in_array($plain, self::METADATA, true)) {
            return 'metadata';
        }

        foreach (($this->interfaces)() as ['address' => $own, 'bits' => $bits]) {
            $network = $own.'/'.$bits;

            // The first address of a network of containers is the machine they run on.
            if ($plain === $own || ($bits < strlen((string) inet_pton($own)) * 8 - 1 && $plain === self::firstOf($own, $bits))) {
                return 'this_server';
            }

            // Beside this server stand its own services. One that is Odoo's has to be named alone.
            if (PublicAddress::isWithin($plain, $network) && ! PrivateNetwork::namesAlone($plain)) {
                return 'beside_this_server';
            }
        }

        return in_array($plain, $this->addressesOfServices(), true) ? 'own_service' : null;
    }

    public static function isAManagementPort(int $port): bool
    {
        return in_array($port, self::MANAGEMENT_PORTS, true);
    }

    /** @return list<array{address: string, bits: int}> */
    public static function interfacesOfThisMachine(): array
    {
        $found = [];

        foreach (net_get_interfaces() ?: [] as $interface) {
            foreach ($interface['unicast'] ?? [] as $one) {
                $address = PublicAddress::plain((string) ($one['address'] ?? ''));
                $mask = @inet_pton((string) ($one['netmask'] ?? ''));

                if ($address !== null && $mask !== false) {
                    $found[] = ['address' => $address, 'bits' => substr_count(implode('', array_map(
                        static fn (string $byte): string => decbin(ord($byte)), str_split($mask),
                    )), '1')];
                }
            }
        }

        return $found;
    }

    private static function firstOf(string $address, int $bits): string
    {
        $packed = (string) inet_pton($address);

        foreach (str_split($packed) as $at => $byte) {
            $kept = max(0, min(8, $bits - $at * 8));
            $packed[$at] = chr(ord($byte) & ((0xFF << (8 - $kept)) & 0xFF));
        }

        $last = strlen($packed) - 1;
        $packed[$last] = chr(ord($packed[$last]) | 1);

        return (string) inet_ntop($packed);
    }

    /** @return list<string> looked up at most once a minute, because this is asked before every request */
    private function addressesOfServices(): array
    {
        if ($this->services === null || $this->services['until'] < time()) {
            $addresses = [];

            foreach (array_unique(($this->hosts)()) as $host) {
                $literal = PublicAddress::plain($host);
                $addresses = [...$addresses, ...($literal === null ? $this->names->resolve($host) : [$literal])];
            }

            $this->services = [
                'until' => time() + self::SECONDS_KEPT,
                'addresses' => array_values(array_filter(array_map(PublicAddress::plain(...), $addresses))),
            ];
        }

        return $this->services['addresses'];
    }
}
