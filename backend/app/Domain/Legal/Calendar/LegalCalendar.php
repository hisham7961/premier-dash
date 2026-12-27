<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Calendar\Dates\ActDates;
use App\Domain\Legal\Calendar\Dates\AgreementDates;
use App\Domain\Legal\Calendar\Dates\ApprovalDates;
use App\Domain\Legal\Calendar\Dates\CaseDates;
use App\Domain\Legal\Calendar\Dates\ChangeDates;
use App\Domain\Legal\Calendar\Dates\ClosingDates;
use App\Domain\Legal\Calendar\Dates\DividendDates;
use App\Domain\Legal\Calendar\Dates\DocumentDates;
use App\Domain\Legal\Calendar\Dates\DutyDates;
use App\Domain\Legal\Calendar\Dates\EvidenceDates;
use App\Domain\Legal\Calendar\Dates\LetterDates;
use App\Domain\Legal\Calendar\Dates\ModuleDates;
use App\Domain\Legal\Calendar\Dates\ProductDates;
use App\Domain\Legal\Calendar\Dates\RegistrationDates;
use App\Domain\Legal\Calendar\Dates\RiskDates;
use App\Domain\Legal\Calendar\Dates\RuleDates;
use App\Domain\Legal\Calendar\Dates\TaskDates;

/**
 * Every date that already stands on a legal record, in one list.
 *
 * It keeps nothing. Each kind of record is asked for its own dates when somebody looks, so a date
 * corrected on the record is corrected here, and no copy of a deadline can go on saying the old one.
 */
final class LegalCalendar
{
    /** @var list<DatedRecords> */
    private readonly array $records;

    /** @param  iterable<DatedRecords>  $others  what other parts of the application keep, by `DatedRecords::TAG` */
    public function __construct(LegalEntityContext $entities, iterable $others = [])
    {
        // In the order a day is read: what the law asks first, then the papers, then our own plans.
        $this->records = [
            new DutyDates, new RiskDates, new CaseDates, new LetterDates,
            new RegistrationDates, new ProductDates, new ModuleDates(ModuleDates::REGISTER), new ModuleDates(ModuleDates::REQUIREMENT),
            new DocumentDates, new EvidenceDates, new ActDates,
            new RuleDates($entities), new ChangeDates($entities),
            new ClosingDates, new ModuleDates(ModuleDates::CONTROL), new ModuleDates(ModuleDates::WORKFLOW),
            new TaskDates, new ApprovalDates,
            new AgreementDates, new DividendDates, ...$others,
        ];
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_map(static fn (DatedRecords $records): string => $records->kind(), $this->records);
    }

    /**
     * @param  list<string>|null  $kinds
     * @return list<CalendarEntry> by day, and within a day in the order above
     */
    public function between(CalendarSpan $span, ?array $kinds = null): array
    {
        $entries = [];

        foreach ($this->asked($kinds) as $records) {
            foreach ($records->between($span) as $entry) {
                $entries[] = $entry;
            }
        }

        usort($entries, static fn (CalendarEntry $a, CalendarEntry $b): int => $a->on <=> $b->on);

        return $entries;
    }

    /**
     * What falls inside a stretch of days, and what fell before it, out of one reading of each kind of record.
     *
     * @param  CalendarSpan  $all  the same stretch begun as far back as anybody looks
     * @param  list<string>  $lookedBack  the kinds asked for what came before
     * @param  list<string>|null  $kinds
     * @return array{before: list<CalendarEntry>, within: list<CalendarEntry>} each as {@see between()} has it
     */
    public function betweenAndBefore(CalendarSpan $span, CalendarSpan $all, array $lookedBack, ?array $kinds = null): array
    {
        $told = ['before' => [], 'within' => []];

        foreach ($this->asked($kinds) as $records) {
            foreach ($records->between(in_array($records->kind(), $lookedBack, true) ? $all : $span) as $entry) {
                $told[$entry->on < $span->from ? 'before' : 'within'][] = $entry;
            }
        }

        foreach ($told as &$entries) {
            usort($entries, static fn (CalendarEntry $a, CalendarEntry $b): int => $a->on <=> $b->on);
        }

        return $told;
    }

    /**
     * @param  list<string>|null  $kinds
     * @return list<CalendarEntry>
     */
    public function withoutADate(CalendarSpan $span, ?array $kinds = null): array
    {
        $entries = [];

        foreach ($this->asked($kinds) as $records) {
            foreach ($records->withoutADate($span) as $entry) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * @param  list<string>|null  $kinds
     * @return list<DatedRecords>
     */
    private function asked(?array $kinds): array
    {
        return $kinds === null
            ? $this->records
            : array_values(array_filter($this->records, static fn (DatedRecords $records): bool => in_array($records->kind(), $kinds, true)));
    }
}
