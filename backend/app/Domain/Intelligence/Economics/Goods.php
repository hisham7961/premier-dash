<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Money\Money;

/** One line of a consignment. A weight or a volume nobody gave is null and never nought. */
final readonly class Goods
{
    public function __construct(public string $key, public string $quantity, public Money $value, public ?string $weight = null, public ?string $volume = null) {}
}
