<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\CalendarView;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Calendar\LeadTime;
use App\Domain\Legal\Calendar\LegalCalendar;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Modules\Due\DueNotices;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What somebody is told about a day on the calendar, ahead of it and once it has passed.
 *
 * What is still open after its day is asked about again until it is closed, at the pace `LeadTime` keeps:
 * the morning after of everybody who may see it, and from then on first of whoever has it.
 *
 * The dates are read from the calendar, which reads them from their records, so a day that was
 * corrected is told of again under its new date and a matter that was settled is not told of at all.
 * A title that can name a person or another company is never repeated here: a notice is kept, and the
 * permission that guards the title is asked on the page it opens. Nor is that of a paper marked
 * privileged, whose day is told only to those who may read it, nor that of one filed under one of
 * several companies: whoever reaches the entity through another of them is told of the day too. Work is
 * told to one person, who has to reach what it is about.
 */
final class DatedNotices
{
    use BidiText;

    /**
     * What a day is told under while it is ahead, and once it has passed.
     *
     * @var array<string, array{0: string, 1: string|null}> by kind and moment
     */
    public const TOLD = [
        'duty:falls_due' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_OBLIGATION_OVERDUE],
        'risk:act_by' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
        'risk:pay_by' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
        'case:act_by' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
        // A hearing that is over is not something anybody failed to do.
        'case:hearing' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, null],
        'letter:answer_by' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
        'task:aimed_for' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
        // Of what a bank or a supplier was asked for, to whoever asked. A colleague has it as a task.
        'closing:needed_by' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
        'registration:runs_out' => [NotificationTypes::LEGAL_RENEWAL_DUE, NotificationTypes::LEGAL_RENEWAL_DUE],
        'document:runs_out' => [NotificationTypes::LEGAL_RENEWAL_DUE, NotificationTypes::LEGAL_RENEWAL_DUE],
        'evidence:runs_out' => [NotificationTypes::LEGAL_RENEWAL_DUE, NotificationTypes::LEGAL_RENEWAL_DUE],
        'act:ends' => [NotificationTypes::LEGAL_RENEWAL_DUE, null],
        'change:takes_effect' => [NotificationTypes::LEGAL_REGULATION_CHANGED, null],
        'agreement:ends' => [NotificationTypes::LEGAL_RENEWAL_DUE, NotificationTypes::LEGAL_RENEWAL_DUE],
        // What was paid under it is on no record, so nobody is told that it was not.
        'agreement:payable' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, null],
        'dividend:pay_by' => [NotificationTypes::LEGAL_DEADLINE_APPROACHING, NotificationTypes::LEGAL_DEADLINE_APPROACHING],
    ];

    /**
     * What is asked about for as long as it is open. A paper that ran out is said once, and so is what
     * proved a duty: it is the duty that is open then.
     *
     * @var list<string> by kind and moment
     */
    private const FOLLOWED = [
        'duty:falls_due', 'risk:act_by', 'case:act_by', 'letter:answer_by', 'task:aimed_for', 'closing:needed_by', 'registration:runs_out', 'dividend:pay_by',
    ];

    /** How far back a passed day is still told of, to somebody who was never told. */
    private const LATE_FOR = 365;

    /** @var array<int, ?Jurisdiction> */
    private array $places = [];

    public function __construct(
        private readonly LegalCalendar $calendar,
        private readonly EntityClock $clock,
        private readonly DueNotices $registers,
    ) {}

    /** @return list<Candidate> */
    public function of(LegalEntity $entity, string $type): array
    {
        $kinds = self::kindsUnder($type);

        if ($kinds === []) {
            return [];
        }

        $today = $this->clock->today($entity);
        // A day wider at each end: it can already be tomorrow, or still be yesterday, where a date falls.
        $since = static fn (CarbonImmutable $from): CalendarSpan => CalendarSpan::forEntity($entity, $from, $today->addDays(LeadTime::STEPS[0] + 1))->withPrivileged();
        $followed = array_map(static fn (string $day): string => explode(':', $day, 2)[0], self::FOLLOWED);
        $elsewhere = in_array('document', $kinds, true) ? $this->registers->papersSpokenFor($entity) : [];

        return array_values(array_filter(array_map(
            fn (CalendarEntry $entry): ?Candidate => self::isToldBy($elsewhere, $entry) ? null : $this->about($entity, $entry, $type),
            [
                // However long ago its day was: what is open is there, and what was closed is not.
                ...$this->calendar->between($since($today->setDate(1900, 1, 1)), array_values(array_intersect($kinds, $followed))),
                ...$this->calendar->between($since($today->subDays(self::LATE_FOR + 1)), array_values(array_diff($kinds, $followed))),
            ],
        )));
    }

    /**
     * Whether a day somebody was told of is still ahead of them, unmet and pressing.
     *
     * A reminder that a later one has taken over from is not asked about: the later one is.
     *
     * @param  array<string, mixed>  $data  what the notice carried
     */
    public function stands(LegalEntity $entity, array $data): bool
    {
        $on = CarbonImmutable::parse((string) $data['on']);
        $key = $data['kind'].':'.$data['record_id'].':'.$data['moment'];

        foreach ($this->calendar->between(CalendarSpan::forEntity($entity, $on, $on)->withPrivileged(), [(string) $data['kind']]) as $entry) {
            if ($entry->key() === $key) {
                $left = $this->daysLeft($entity, $entry);

                return ! $entry->handedIn && $left <= LeadTime::PRESSING && self::stepOf($entry, $left) === $data['step']
                    && ! self::isToldBy($entry->kind === 'document' ? $this->registers->papersSpokenFor($entity) : [], $entry);
            }
        }

        return false;
    }

    /**
     * The end of a paper that an entry of a register rests on is told by the register.
     *
     * @param  array<string, true>  $papers  as {@see DueNotices::papersSpokenFor()} gives them
     */
    private static function isToldBy(array $papers, CalendarEntry $entry): bool
    {
        return $entry->kind === 'document' && isset($papers[$entry->id.' '.$entry->on]);
    }

    private function about(LegalEntity $entity, CalendarEntry $entry, string $type): ?Candidate
    {
        $told = self::TOLD[$entry->kind.':'.$entry->moment] ?? null;

        // Done, as somebody recorded it. Whether anything shows it is the evidence register's question.
        // And what nothing is recorded about since an earlier period is one matter for the company,
        // told of with the look that found it and not once for each day.
        if ($told === null || $entry->on === null || $entry->handedIn || $entry->untold) {
            return null;
        }

        $left = $this->daysLeft($entity, $entry);
        $step = self::stepOf($entry, $left);
        $passed = $left < 0;
        $again = $passed && $step !== LeadTime::PASSED;
        $isWork = $entry->standing === DateStanding::OURS;

        if ($step === null || $told[$passed ? 1 : 0] !== $type || ($isWork && ! self::isStillTheirs($entity, $entry))) {
            return null;
        }

        $companies = EntityBooks::verifiedCompanies($entity);
        // Whoever holds the work reaches what it came under, or they would not be told of it.
        $isForAll = $isWork || $entry->filedUnder === [] || (count($companies) === 1 && array_diff($entry->filedUnder, $companies) === []);
        $matter = 'legal_date:'.$entry->key().':'.$entry->on;
        $afterwards = $matter.':'.LeadTime::PASSED;

        return new Candidate(
            type: $type,
            companyId: $entry->companyId ?? $companies[0] ?? null,
            dedupeKey: $matter.':'.$step,
            severity: self::severityOf($left, $isWork),
            title: self::title($entry, $left, 'en'),
            titleAr: self::title($entry, $left, 'ar'),
            body: self::body($entity, $entry, 'en', $again, $isForAll),
            bodyAr: self::body($entity, $entry, 'ar', $again, $isForAll),
            data: array_filter([
                'kind' => $entry->kind,
                'record_id' => $entry->id,
                'moment' => $entry->moment,
                'on' => $entry->on,
                'step' => $step,
                'days_remaining' => $left,
                'asked_again' => $again ? true : null,
                'legal_entity_id' => (int) $entity->id,
                'legal_risk_id' => $entry->kind === 'risk' ? $entry->id : null,
            ], static fn (mixed $value): bool => $value !== null),
            deepLink: $entry->link,
            days: $type === NotificationTypes::LEGAL_OBLIGATION_OVERDUE ? -$left : $left,
            // "Tell me 30 days out" is at most 30 days left; "tell me when it is 5 days late" is at least 5.
            daysComparison: $type === NotificationTypes::LEGAL_OBLIGATION_OVERDUE ? 'at_least' : 'at_most',
            // Work is told to whoever holds it. The law's own dates are told to everybody who may see them.
            onlyForUserId: $isWork ? $entry->holderId : null,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
            alsoRequires: $entry->needs === null ? [] : [$entry->needs],
            // Work and a closing are about the books they name, and holding another company of the entity is
            // not holding those. The day of a letter filed under one of them is told to all, without its words.
            companyDecides: $isWork && $entry->companyId !== null,
            // Taking it on ahead of the day answers the reminders and not the day itself passing unmet.
            matter: $passed ? $afterwards : $matter,
            askedBefore: $again ? [$matter, $afterwards] : [],
            firstTo: $again && $entry->holderId !== null ? [$entry->holderId] : [],
            followsUp: $left < -self::LATE_FOR,
        );
    }

    /** Whether somebody has this work and still reaches every company that what it is about came under. */
    private static function isStillTheirs(LegalEntity $entity, CalendarEntry $entry): bool
    {
        if ($entry->holderId === null || $entry->filedUnder === []) {
            return $entry->holderId !== null;
        }

        $holder = User::query()->find($entry->holderId);

        return $holder !== null && LegalEntityContext::keptFrom($holder, (int) $entity->id, $entry->filedUnder) === [];
    }

    /** What nobody has to do anything about any more is not asked about a second time. */
    private static function stepOf(CalendarEntry $entry, int $daysLeft): ?string
    {
        return $daysLeft < 0 && ! in_array($entry->kind.':'.$entry->moment, self::FOLLOWED, true)
            ? LeadTime::PASSED
            : LeadTime::stepOf($daysLeft);
    }

    private static function severityOf(int $daysLeft, bool $isWork): string
    {
        if ($isWork) {
            return $daysLeft < 0 ? 'warning' : 'info';
        }

        return $daysLeft <= 7 ? 'danger' : 'warning';
    }

    private static function title(CalendarEntry $entry, int $daysLeft, string $locale): string
    {
        return (string) __(
            'monitoring.notice.'.$entry->kind.'.'.$entry->moment.'.'.($daysLeft < 0 ? 'passed' : 'ahead'),
            ['when' => LeadTime::inWords($daysLeft, $locale)],
            $locale,
        );
    }

    private static function body(LegalEntity $entity, CalendarEntry $entry, string $locale, bool $again, bool $isForAll): string
    {
        $title = match (true) {
            $entry->namesSomebody || $entry->needs !== null || ! $isForAll => null,
            // One notice goes to everybody. Which tax it is for is read on the entity's own file by whoever may.
            $entry->namesATax => (string) __('legal_entities.a_tax_registration', [], $locale),
            default => $entry->title[$locale] ?? $entry->title['en'] ?? null,
        };
        $words = (string) __('monitoring.notice_about.'.($title === null ? 'unnamed' : 'named'), [
            'entity' => self::isolated($entity->displayName($locale)),
            'title' => self::isolated($title),
            'on' => PeriodName::day((string) $entry->on, $locale),
        ], $locale).($again ? ' '.__('monitoring.still_open', [], $locale) : '');

        // A day that is not certain is not passed on as one that is.
        return $entry->standing === DateStanding::UNCERTAIN && $entry->because !== null
            ? $words.' '.CalendarView::why($entry->because)[$locale]
            : $words;
    }

    private function daysLeft(LegalEntity $entity, CalendarEntry $entry): int
    {
        $today = $this->clock->todayWhere($entry->zone, $this->place($entry->jurisdictionId ?? $entity->jurisdiction_id));

        return (int) $today->diffInDays(CarbonImmutable::parse((string) $entry->on, $today->getTimezone()), false);
    }

    private function place(?int $id): ?Jurisdiction
    {
        return $id === null ? null : ($this->places[$id] ??= Jurisdiction::query()->find($id));
    }

    /** @return list<string> */
    private static function kindsUnder(string $type): array
    {
        $kinds = [];

        foreach (self::TOLD as $day => $types) {
            if (in_array($type, $types, true)) {
                $kinds[] = explode(':', $day, 2)[0];
            }
        }

        return array_values(array_unique($kinds));
    }
}
