<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

/** What one order, payment or parcel was charged with, beside what it was charged on. */
final readonly class Charge
{
    /** @param  ?string  $taken  null where the source did not tell it: that is not nought */
    public function __construct(public string $key, public string $number, public string $on, public string $amount, public ?string $taken, public string $currency, public ?string $link = null) {}
}
