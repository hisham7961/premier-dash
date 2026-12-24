<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;

/** One figure beside what was found, and whether it speaks for the finding, against it, or for another reason. */
final readonly class Clue
{
    public const SUPPORTS = 'supports';

    public const CONTRADICTS = 'contradicts';

    /** Something else would look the same. */
    public const ALTERNATIVE = 'alternative';

    public const UNKNOWN = 'unknown';

    /** It hardly moved, so it says nothing for or against. */
    public const STILL = 'still';

    public function __construct(
        public string $key,
        public string $role,
        public string $metric,
        public Metric $now,
        public Metric $before,
        /** In hundredths of what it was, or in points where it is a share itself. Null where it cannot be told. */
        public ?string $change,
        public bool $inPoints,
        public DateRange $days,
        public DateRange $daysBefore,
    ) {}
}
