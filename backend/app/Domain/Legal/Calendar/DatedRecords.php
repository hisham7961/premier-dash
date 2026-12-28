<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

/** One kind of record that carries a date, read where it is kept. */
interface DatedRecords
{
    /** What another part of the application keeps with a date of its own is tagged with this, and stands in the same calendar. */
    public const string TAG = 'legal.dated_records';

    public function kind(): string;

    /** @return iterable<CalendarEntry> what falls inside the span */
    public function between(CalendarSpan $span): iterable;

    /** @return iterable<CalendarEntry> what should have a date and has none */
    public function withoutADate(CalendarSpan $span): iterable;
}
