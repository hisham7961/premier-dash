<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

/** One thing found in an account, as the provider tells of it. It belongs to nobody yet. */
final readonly class FoundSource
{
    public function __construct(public string $kind, public string $key, public string $name, public ?string $currency, public ?string $zone, public ?bool $isTaxInside) {}
}
