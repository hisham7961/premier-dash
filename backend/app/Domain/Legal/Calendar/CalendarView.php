<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Capabilities\PagesOfParts;
use App\Domain\Legal\CrossBorder\TwoSides;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalHoliday;
use App\Models\LegalHolidayYear;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

/** The calendar as one reader sees it: their entities, their language, and each place's own today. */
final class CalendarView
{
    public const LIMIT = 500;

    /** The days that leave something undone once they are gone. */
    private const CAN_BE_MISSED = ['falls_due', 'act_by', 'pay_by', 'answer_by', 'runs_out', 'aimed_for', 'needed_by', 'review_by', 'test_by', 'put_right_by'];

    /** The records that have such a day. */
    private const LEAVE_SOMETHING_UNDONE = [
        'duty', 'risk', 'case', 'letter', 'registration', 'document', 'evidence', 'closing', 'task', 'register', 'requirement', 'control', 'workflow',
        'dividend', 'product',
    ];

    /** Before any record there is, so that nothing unmet falls off the end of the list by itself. */
    private const WORK = 'task';

    private const EVER = '1900-01-01';

    /** Why a day stands as it does, whose words are kept in two places. */
    private const REASON = 'because';

    /** @var array<int, LegalEntity> */
    private array $named = [];

    /** @var list<int> the companies the reader holds, whichever the page is narrowed to */
    private array $held = [];

    /** @var array<int, true> the work whose words the reader is not told */
    private array $closedWork = [];

    /** @var array<int, ?Jurisdiction> */
    private array $places = [];

    /** @var array<string, string> the day it is, by the clock a line names and the place it stands under */
    private array $todays = [];

    /** @var list<int>|null the places asked about, or null for every one of them */
    private ?array $within = null;

    /** @var array<string, array{code: string, en: string, ar: string}> */
    private array $words = [];

    private RegistrationDisclosure $taxes;

    public function __construct(
        private readonly LegalCalendar $calendar,
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly TwoSides $sides,
        private readonly PagesOfParts $pages,
        private readonly WorkingDays $days = new WorkingDays,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    /**
     * @param  list<string>|null  $kinds
     * @param  RegistrationDisclosure|null  $taxes  what the reader may be told of tax registrations, and without it nothing
     * @param  WorkIsAbout|null  $work  what the reader may be told of work, and without it nothing
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    public function answer(
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?LegalEntity $entity,
        ?int $companyId,
        ?array $kinds,
        bool $withSettled,
        bool $mayNamePeople,
        ?int $jurisdictionId = null,
        ?RegistrationDisclosure $taxes = null,
        bool $mayReadOfHarm = false,
        ?WorkIsAbout $work = null,
    ): array {
        $this->taxes = $taxes ?? RegistrationDisclosure::visibleTo(null);
        $this->todays = [];
        $this->within = $jurisdictionId === null ? null : Jurisdiction::idsWithin($jurisdictionId);
        $this->named = LegalEntity::query()
            ->whereKey($entity === null ? $this->entities->ids() : [$entity->id])
            ->get()->keyBy('id')->all();

        $ofTheCompany = $companyId === null ? null : $this->holding($companyId);
        $theirs = fn (CalendarEntry $entry): bool => ($ofTheCompany === null
            || $entry->companyId === $companyId
            || ($entry->companyId === null && ($entry->legalEntityId === null || in_array($entry->legalEntityId, $ofTheCompany, true))))
            && ($this->within === null || in_array((int) $this->placeOf($entry)?->id, $this->within, true));

        $span = fn (CarbonImmutable $a, CarbonImmutable $b, bool $settled): CalendarSpan => $entity === null
            ? CalendarSpan::forTheReader($a, $b, $settled)
            : CalendarSpan::forEntity($entity, $a, $b, $settled);

        // A duty nobody met does not leave the page because the page starts today, nor because it
        // has been unmet for a long time.
        $undone = array_values(array_intersect($kinds ?? self::LEAVE_SOMETHING_UNDONE, self::LEAVE_SOMETHING_UNDONE));
        // What is settled is left out of what was missed, so where it is asked for the two are not one question.
        ['before' => $before, 'within' => $within] = $withSettled
            ? [
                'before' => $this->calendar->between($span(CarbonImmutable::parse(self::EVER), $from->subDay(), false), $undone),
                'within' => $this->calendar->between($span($from, $to, true), $kinds),
            ]
            : $this->calendar->betweenAndBefore($span($from, $to, false), $span(CarbonImmutable::parse(self::EVER), $to, false), $undone, $kinds);
        $within = array_values(array_filter($within, $theirs));
        $undated = array_values(array_filter($this->calendar->withoutADate($span($from, $to, false), $kinds), $theirs));
        $missed = array_values(array_filter($before, fn (CalendarEntry $entry): bool => $theirs($entry) && $this->isMissed($entry)));

        $words = [...$missed, ...$within, ...$undated];
        $this->held = $this->companies->grantedIds();
        $companies = $this->companyNames($words);
        $people = $this->peopleNames($words);
        $this->closedWork = self::closedWork($words, $work ?? WorkIsAbout::to(null));
        $present = fn (CalendarEntry $entry): array => $this->present($entry, $companies, $people, $entry->tellsOfHarm ? $mayReadOfHarm : $mayNamePeople);

        return [
            'data' => [
                'missed' => array_map($present, array_slice($missed, 0, self::LIMIT)),
                'entries' => array_map($present, array_slice($within, 0, self::LIMIT)),
                'undated' => array_map($present, array_slice($undated, 0, self::LIMIT)),
                'holidays' => $this->holidays($from, $to),
            ],
            'meta' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'today' => $entity === null ? BusinessTime::today()->toDateString() : $this->clock->today($entity)->toDateString(),
                'counts' => [
                    'missed' => count($missed),
                    'entries' => count($within),
                    'undated' => count($undated),
                    'uncertain' => count(array_filter($within, static fn (CalendarEntry $e): bool => $e->standing === DateStanding::UNCERTAIN)),
                ],
                'limit' => self::LIMIT,
                'kinds' => Worded::all('calendar_kind', $this->calendar->kinds()),
                'working_days' => $this->whatIsKnownOfWorkingDays($from, $to),
            ],
        ];
    }

    /**
     * @param  list<CalendarEntry>  $entries
     * @return array<int, true>
     */
    private static function closedWork(array $entries, WorkIsAbout $about): array
    {
        $numbers = array_values(array_unique(array_column(array_filter($entries, static fn (CalendarEntry $entry): bool => $entry->kind === self::WORK), 'id')));

        return $numbers === [] ? [] : $about->closedAmong(Task::query()->whereKey($numbers)->get(['id', 'kind', 'subject_type', 'subject_id']));
    }

    private function isMissed(CalendarEntry $entry): bool
    {
        return in_array($entry->moment, self::CAN_BE_MISSED, true) && ! $entry->settled && ! $entry->untold
            && $entry->on !== null && $entry->on < $this->todayFor($entry);
    }

    /**
     * @param  array<int, string>  $companies
     * @param  array<int, string>  $people
     * @return array<string, mixed>
     */
    private function present(CalendarEntry $entry, array $companies, array $people, bool $mayNamePeople): array
    {
        $entity = $entry->legalEntityId === null ? null : ($this->named[$entry->legalEntityId] ?? null);
        $place = $this->placeOf($entry);
        // The day of a paper is the entity's own. Its name is for whoever holds every company it came under,
        // and its page is closed to the others.
        $isClosed = array_diff($entry->filedUnder, $this->held, $this->entities->givenWhole()[(int) $entry->legalEntityId] ?? []) !== [];
        $withheld = $isClosed || ($entry->kind === self::WORK ? isset($this->closedWork[$entry->id]) : $entry->namesSomebody && ! $mayNamePeople)
            || ($entry->withEntity !== null && $this->sides->held($entry->withEntity) === null);
        $isSomeTax = $entry->namesATax && ! $this->taxes->opensAt((int) $entry->legalEntityId);
        $day = $entry->on === null || $place === null ? null : $this->days->dayIn($place, $entry->on);

        return [
            'key' => $entry->key(),
            'id' => $entry->id,
            'kind' => $this->worded('calendar_kind', $entry->kind),
            'moment' => $this->worded('calendar_moment', $entry->moment),
            'on' => $entry->on,
            'days_left' => $entry->on === null
                ? null
                : (int) CarbonImmutable::parse($this->todayFor($entry))->diffInDays(CarbonImmutable::parse($entry->on), false),
            'is_missed' => $this->isMissed($entry),
            'standing' => $this->worded('date_standing', $entry->standing),
            'because' => $entry->because === null ? null : $this->worded(self::REASON, $entry->because),
            'title' => match (true) {
                $withheld => null,
                $isSomeTax => array_combine(['en', 'ar'], RegistrationDisclosure::called()),
                default => $entry->title,
            },
            // Named rather than left out: a line with no words would read as a record with no title.
            'is_title_withheld' => $withheld,
            // Why the line says only that it is a tax registration, and not which.
            'withheld_because' => $isSomeTax ? $this->taxes->why((int) $entry->legalEntityId) : null,
            'entity' => $entity === null ? null : [
                'id' => (int) $entity->id, 'name' => $entity->displayName('en'), 'name_ar' => $entity->displayName('ar'),
            ],
            'company' => $entry->companyId === null || ! isset($companies[$entry->companyId])
                ? null
                : ['id' => $entry->companyId, 'name' => $companies[$entry->companyId]],
            'jurisdiction' => $place?->only(['id', 'code', 'name', 'name_ar']),
            'zone' => $entry->zone,
            'day' => $day === null ? null : DayOff::named($day),
            // What its own rule makes of a day off: moved it, may still move it, or says nothing.
            'day_off' => DayOff::worded($entry->dayOff),
            'moved_from' => $entry->movedFrom,
            // A day stands whether or not its part of the centre is on, and a part that is off has no page.
            'link' => $isClosed || ! $this->pages->isOpen($entry->link, $entry->legalEntityId, $entry->companyId) ? null : $entry->link,
            'holder' => $entry->withAnEmployee !== null ? ['id' => null, 'name' => (string) WhoHasIt::named($entry->withAnEmployee, Auth::user())] : ($entry->holderId === null || ! isset($people[$entry->holderId])
                ? null
                : ['id' => $entry->holderId, 'name' => $people[$entry->holderId]]),
            'rule_version_id' => $entry->ruleVersionId,
            'is_settled' => $entry->settled,
            'is_handed_in' => $entry->handedIn,
        ];
    }

    /**
     * Said in both languages once for each word: a page says the same few of fifteen hundred lines.
     *
     * @return array{code: string, en: string, ar: string}
     */
    private function worded(string $group, string $code): array
    {
        return $this->words[$group.' '.$code] ??= $group === self::REASON ? self::why($code) : Worded::of($group, $code);
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function why(string $code): array
    {
        return Worded::of(array_key_exists($code, MissingFacts::NO_DATE) ? 'no_date' : 'date_because', $code);
    }

    private function todayFor(CalendarEntry $entry): string
    {
        $place = $this->placeOf($entry);

        // Asked two or three times of every line, and a year of a whole business has thousands.
        return $this->todays[$entry->zone.' '.$place?->id] ??= $this->clock->todayWhere($entry->zone, $place)->toDateString();
    }

    private function placeOf(CalendarEntry $entry): ?Jurisdiction
    {
        return $this->place($entry->jurisdictionId ?? ($entry->legalEntityId === null
            ? null
            : ($this->named[$entry->legalEntityId] ?? null)?->jurisdiction_id));
    }

    /** One at a time, so that the places above it can be walked from it. */
    private function place(?int $id): ?Jurisdiction
    {
        if ($id === null) {
            return null;
        }

        return $this->places[$id] ??= Jurisdiction::query()->find($id);
    }

    /** @return list<int> the entities whose verified books are this company's */
    private function holding(int $companyId): array
    {
        return array_values(array_map(
            static fn (LegalEntity $entity): int => (int) $entity->id,
            array_filter($this->named, static fn (LegalEntity $entity): bool => in_array($companyId, EntityBooks::verifiedCompanies($entity), true)),
        ));
    }

    /**
     * Only of companies this reader may be told of.
     *
     * @param  list<CalendarEntry>  $entries
     * @return array<int, string>
     */
    private function companyNames(array $entries): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (CalendarEntry $e): ?int => $e->companyId, $entries))));

        return $ids === [] ? [] : $this->companies->nameable($ids)->map(static fn (Company $company): string => (string) $company->name)->all();
    }

    /**
     * @param  list<CalendarEntry>  $entries
     * @return array<int, string>
     */
    private function peopleNames(array $entries): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn (CalendarEntry $e): ?int => $e->holderId, $entries))));

        return $ids === [] ? [] : User::query()->whereKey($ids)->pluck('name', 'id')->all();
    }

    /** @return list<array{on: string, name: string, name_ar: string, jurisdiction: array<string, mixed>|null}> */
    private function holidays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return LegalHoliday::query()
            ->whereIn('jurisdiction_id', array_keys($this->placesOfTheEntities()))
            ->when($this->within !== null, fn ($q) => $q->whereIn('jurisdiction_id', $this->within))
            ->whereDate('observed_on', '>=', $from->toDateString())
            ->whereDate('observed_on', '<=', $to->toDateString())
            ->orderBy('observed_on')->orderBy('id')->get()
            ->map(fn (LegalHoliday $day): array => [
                'on' => $day->observed_on->toDateString(),
                'name' => $day->name,
                'name_ar' => $day->name_ar,
                'jurisdiction' => $this->place((int) $day->jurisdiction_id)?->only(['id', 'code', 'name', 'name_ar']),
            ])->all();
    }

    /**
     * For each place an entity is in and each year asked about, whether anybody recorded its working days.
     *
     * @return list<array<string, mixed>>
     */
    private function whatIsKnownOfWorkingDays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $known = [];

        foreach ($this->homes() as $home) {
            $lineage = array_map(static fn (Jurisdiction $step): int => (int) $step->id, $home->lineage());
            $lists = LegalHolidayYear::query()->with('jurisdiction:id,name,name_ar')->whereIn('jurisdiction_id', $lineage)
                ->whereBetween('year', [$from->year, $to->year])->get()->groupBy('year');

            for ($year = $from->year; $year <= $to->year; $year++) {
                $ofIt = $lists->get($year) ?? collect();
                $known[] = [
                    'jurisdiction' => $home->only(['id', 'code', 'name', 'name_ar']),
                    'year' => $year,
                    'weekend' => collect($home->lineage())->first(static fn (Jurisdiction $step): bool => is_array($step->weekend_days))?->weekend_days,
                    // Null where nobody recorded a list at all, which is not a year without holidays.
                    'is_complete' => LegalHolidayYear::areWhole($ofIt),
                    'not_whole' => LegalHolidayYear::notWhole($ofIt),
                ];
            }
        }

        return $known;
    }

    /** @return array<int, Jurisdiction> */
    private function placesOfTheEntities(): array
    {
        $places = [];

        foreach ($this->homes() as $home) {
            foreach ($home->lineage() as $step) {
                $places[(int) $step->id] = $step;
            }
        }

        return $places;
    }

    /** @return array<int, Jurisdiction> */
    private function homes(): array
    {
        $homes = [];

        foreach ($this->named as $entity) {
            $home = $this->place($entity->jurisdiction_id === null ? null : (int) $entity->jurisdiction_id);

            if ($home !== null) {
                $homes[(int) $home->id] = $home;
            }
        }

        return $homes;
    }
}
