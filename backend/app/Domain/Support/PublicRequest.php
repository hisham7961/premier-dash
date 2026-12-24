<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * The options of a request that may only ever reach the open internet.
 *
 * One lookup, every answer judged by {@see PublicAddress}, and the request tied to what was judged. For
 * one hop: whoever follows a redirect asks again with the next address.
 *
 * It has no exception to give. An address inside that somebody approved for an Odoo account is refused
 * here like any other, because this class has never heard of such an approval.
 */
final class PublicRequest
{
    public function __construct(private readonly HostNames $names) {}

    /**
     * @param  string|null  $way  the operator's way out for this kind of work, see {@see WayOut::to()}
     * @return array<string, mixed> for `Http::withOptions()`
     *
     * @throws AddressRefused
     */
    public function optionsFor(string $url, ?string $way = null): array
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new AddressRefused(AddressRefused::NOT_ENCRYPTED);
        }

        return PublicAddress::pinnedTo($url, $this->judged((string) parse_url($url, PHP_URL_HOST)), $way);
    }

    /**
     * Every address of a host, all of them public.
     *
     * One that is not refuses the host: which of its addresses a client picks is not left to chance.
     *
     * @return non-empty-list<string>
     *
     * @throws AddressRefused
     */
    public function judged(string $host): array
    {
        $host = trim(strtolower($host), '[]');
        $literal = PublicAddress::plain($host);
        $addresses = $literal === null ? $this->names->resolve($host) : [$literal];

        if ($addresses === []) {
            throw new AddressRefused(AddressRefused::DOES_NOT_RESOLVE);
        }

        foreach ($addresses as $address) {
            if (! PublicAddress::is($address)) {
                throw new AddressRefused(AddressRefused::NOT_PUBLIC);
            }
        }

        return array_values($addresses);
    }
}
