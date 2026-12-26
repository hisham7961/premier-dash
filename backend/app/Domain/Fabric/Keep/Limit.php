<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Keep;

use Carbon\CarbonImmutable;

/** How long a dataset of a company stays, and whose rule that is. Without days it stays. */
final readonly class Limit
{
    /**
     * @param  ?int  $days  the longest of all rules that say something, once the company has one of its own
     * @param  ?string  $whose  `company`, or the code of the rule that is longer than its own
     * @param  ?int  $own  what the company chose
     */
    public function __construct(public string $dataset, public ?int $days = null, public ?string $whose = null, public ?int $own = null, public ?int $version = null, public ?string $setBy = null, public ?CarbonImmutable $setAt = null) {}
}
