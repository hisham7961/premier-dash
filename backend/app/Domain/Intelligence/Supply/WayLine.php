<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Money\Money;

/** One article of a consignment as it was sent. What nobody told is null and never nought. */
final readonly class WayLine
{
    /**
     * @param  ?Money  $value  what was paid to the supplier for all of it
     * @param  ?string  $received  what came in of it so far
     */
    public function __construct(public string $key, public ?string $quantity, public ?Money $value, public ?string $received = null, public ?string $weight = null, public ?string $volume = null) {}
}
