<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use Brick\Math\BigDecimal;

/** How much of the group's currency one unit of a company's was worth, or why nobody can say. */
final readonly class Rate
{
    /** @param  list<array{code: string, with: array<string, scalar|null>}>  $missing */
    public function __construct(
        public ?BigDecimal $value,
        /** Which rule gave it, or null where both are one currency and nothing was translated. */
        public ?string $basis,
        /** The day it is of, or the month an average is over. */
        public string $period,
        public array $missing = [],
        public ?string $missingOn = null,
        public int $days = 1,
        /** The day it was given on, and for an average the earliest of those it was made of. */
        public ?string $givenOn = null,
    ) {}
}
