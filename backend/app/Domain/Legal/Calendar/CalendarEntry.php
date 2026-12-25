<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Domain\Legal\RecordPage;
use App\Models\Task;

/**
 * One date that already stands on a record, or the place where one should be.
 *
 * It points at the record and copies nothing out of it but the day, so correcting the record corrects
 * the calendar.
 */
final readonly class CalendarEntry
{
    /** Where the record is read. */
    public ?string $link;

    /**
     * @param  string  $kind  what sort of record it is
     * @param  string  $moment  what the day is for that record
     * @param  string|null  $on  the calendar day where it falls, or null where it cannot be worked out
     * @param  string|null  $because  why it stands as it does
     * @param  array{en: ?string, ar: ?string}  $title
     * @param  bool  $namesSomebody  its title can name a person or another company
     * @param  bool  $handedIn  somebody recorded it as done, and nothing accepted shows it yet
     * @param  string|null  $movedFrom  the day off its own rule moved it from
     * @param  string|null  $dayOff  what a day off does to it, one of `DayOff::ALL`
     * @param  string|null  $needs  a permission beyond the calendar's own that somebody has to hold to be told of it
     * @param  bool  $namesATax  its title says which tax the entity is registered for
     * @param  bool  $untold  its day was over before anybody looked, and nothing says whether it was met
     * @param  bool  $tellsOfHarm  whom its title can name is somebody a product hurt, and that has a permission of its own
     * @param  list<int>  $filedUnder  the companies the paper or the letter came under, all of which somebody has to hold to be told its title
     * @param  string|null  $part  which of the lists its number is from, where records of one kind are kept in several
     * @param  int|null  $withEntity  another of the owner's own entities its title can name, which somebody has to hold to be told it
     */
    public function __construct(
        public string $kind,
        public int $id,
        public string $moment,
        public ?string $on,
        public string $standing,
        public ?string $because,
        public array $title,
        public ?int $legalEntityId = null,
        public ?int $companyId = null,
        public ?int $jurisdictionId = null,
        public ?string $zone = null,
        ?string $link = null,
        public ?int $holderId = null,
        public ?int $ruleVersionId = null,
        public bool $settled = false,
        public bool $namesSomebody = false,
        public bool $handedIn = false,
        public ?string $movedFrom = null,
        public ?string $dayOff = null,
        public ?string $needs = null,
        public bool $namesATax = false,
        public bool $untold = false,
        public bool $tellsOfHarm = false,
        public array $filedUnder = [],
        /** The piece of work itself where an employee has it, who is no number among the people. */
        public ?Task $withAnEmployee = null,
        public ?string $part = null,
        public ?int $withEntity = null,
    ) {
        $this->link = RecordPage::of($link, $legalEntityId);
    }

    /** What tells this day from every other, across records and across one record's several days. */
    public function key(): string
    {
        return $this->kind.':'.($this->part === null ? '' : $this->part.'.').$this->id.':'.$this->moment;
    }
}
