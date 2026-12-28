<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Economics\Left;

/** One order of a store with what it left, in its own currency. */
final readonly class OrderLeft
{
    /** @param  Metric  $ordered  what the customer owed, with tax and before anything was given back */
    public function __construct(
        public int $id,
        public int $company,
        public int $source,
        public string $sourceName,
        public string $key,
        public ?string $number,
        public string $day,
        public string $state,
        public ?string $country,
        public string $currency,
        public Metric $ordered,
        public Left $left,
        public bool $isCosted,
    ) {}
}
