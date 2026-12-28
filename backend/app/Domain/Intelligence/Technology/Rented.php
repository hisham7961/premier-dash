<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use App\Domain\Money\Money;

/** One thing that is rented by the month, and what was seen of its use. */
final readonly class Rented
{
    /**
     * @param  ?Money  $aMonth  null where nobody tells its price
     * @param  list<string>  $busy  the busiest it was on each day it was watched, of a hundred; none is not watched
     * @param  ?int  $source  who tells of it
     */
    public function __construct(public string $key, public string $kind, public string $name, public ?string $state, public ?Money $aMonth = null, public ?int $seats = null, public ?int $seatsUsed = null, public array $busy = [], public ?int $source = null) {}
}
