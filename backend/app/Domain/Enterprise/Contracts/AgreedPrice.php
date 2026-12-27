<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

/** The price for one piece by a verified list, with the contract it is from. */
final readonly class AgreedPrice
{
    /** @param  bool  $isNet  without tax */
    public function __construct(public int $term, public string $price, public string $currency, public bool $isNet, public string $where, public string $link) {}
}
