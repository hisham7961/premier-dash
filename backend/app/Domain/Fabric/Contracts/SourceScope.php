<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/**
 * Whose a fact is and where it came from. Made from the source a person gave to a company, and never from a request,
 * a file or what a provider sent.
 */
final readonly class SourceScope
{
    public function __construct(
        public int $company,
        public int $source,
        public int $account,
        public string $provider,
        public ?string $currency = null,
        public string $zone = 'UTC',
        public ?bool $isTaxInside = null,
    ) {}
}
