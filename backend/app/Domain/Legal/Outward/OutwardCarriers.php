<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use Illuminate\Contracts\Container\Container;

/**
 * The connections to the outside this installation has, by the operation each can carry.
 *
 * It is shipped empty. A filing brings its own, because which authority it goes to is on the filing.
 */
final class OutwardCarriers
{
    /** @var array<string, class-string<OutwardCarrier>> */
    private array $carriers = [];

    public function __construct(private readonly Container $container) {}

    /** @param  class-string<OutwardCarrier>  $carrier */
    public function register(string $operation, string $carrier): void
    {
        $this->carriers[$operation] = $carrier;
    }

    public function for(string $operation): ?OutwardCarrier
    {
        return isset($this->carriers[$operation]) ? $this->container->make($this->carriers[$operation]) : null;
    }

    /** @return list<string> */
    public function operations(): array
    {
        return array_keys($this->carriers);
    }
}
