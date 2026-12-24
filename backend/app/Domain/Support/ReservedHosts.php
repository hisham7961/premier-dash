<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Closure;

/**
 * Places inside the network that were opened for one client, and are nobody else's to call.
 *
 * Most of what goes out of this server may only reach the open internet and refuses such a place anyway.
 * What does speak to the private network, because its own partner stands there, asks here as well. Whoever
 * keeps such a place says so when the application starts.
 */
final class ReservedHosts
{
    /** @var list<Closure(string): bool> */
    private array $kept = [];

    /** @param Closure(string): bool $holds whether a host, as a name or as an address, is such a place */
    public function keep(Closure $holds): void
    {
        $this->kept[] = $holds;
    }

    public function has(string $host): bool
    {
        $host = trim(strtolower($host), '[]');

        return array_any($this->kept, static fn (Closure $holds): bool => $holds($host));
    }
}
