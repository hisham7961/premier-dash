<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Models\LegalHoliday;

/** What kind of day one date is in one place, as far as anybody recorded. */
final readonly class WorkingDay
{
    public const WORKING = 'working';

    public const WEEKEND = 'weekend';

    public const HOLIDAY = 'holiday';

    /** The weekend or that year's holidays are not on record, so nobody can say. */
    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const ALL = [self::WORKING, self::WEEKEND, self::HOLIDAY, self::UNKNOWN];

    public function __construct(
        public string $on,
        public string $state,
        public ?LegalHoliday $holiday = null,
    ) {}
}
