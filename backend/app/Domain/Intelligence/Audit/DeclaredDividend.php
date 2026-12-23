<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/** One decision of a company's owners to pay out profit, as somebody put it on record. */
final readonly class DeclaredDividend
{
    /** @param  ?string  $on  the day it was decided, or null where the record says that day is not known */
    public function __construct(public ?string $on, public string $amount, public string $currency) {}

    /** Whether it can have allowed a distribution of that day. One with no day on record is given the benefit of the doubt. */
    public function hadBeenDecidedBy(string $day): bool
    {
        return $this->on === null || $this->on <= $day;
    }
}
