<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\CalendarView;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Calendar\LeadTime;
use App\Domain\Legal\Calendar\LegalCalendar;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityClock;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What somebody is told about a day on the calendar, ahead of it and once it has passed.
 *
 * The dates are read from the calendar, which reads them from their records, so a day that was
 * corrected is told of again under its new date and a matter that was settled is not told of at all.
 * A title that can name a person or another company is never repeated here: a notice is kept, and the
 * permission that guards the title is asked on the page it opens. Nor is that of a paper marked
 * privileged, whose day is told only to those who may read it.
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
        'registration:runs_out' => [NotificationTypes::LEGAL_RENEWAL_DUE, NotificationTypes::LEGAL_RENEWAL_DUE],
        'document:runs_out' => [NotificationTypes::LEGAL_RENEWAL_DUE, NotificationTypes::LEGAL_RENEWAL_DUE],
        'evidence:runs_out' => [NotificationTypes::LEGAL_RENEWAL_DUE, NotificationTypes::LEGAL_RENEWAL_DUE],
        'act:ends' => [NotificationTypes::LEGAL_RENEWAL_DUE, null],
        'change:takes_effect' => [NotificationTypes::LEGAL_REGULATION_CHANGED, null],
    ];

    /** How far back a passed day is still told of, to somebody who was never told. */
    private const LATE_FOR = 365;

    /** @var array<int, ?Jurisdiction> */
    private array $places = [];

    public function __construct(private readonly LegalCalendar $calendar, private readonly EntityClock $clock) {}

    /** @return list<Candidate> */
    public function of(LegalEntity $entity, string $type): array
    {
        $kinds = self::kindsUnder($type);

        if ($kinds === []) {
            return [];
        }

        $today = $this->clock->today($entity);
        // A day wider at each end: it can already be tomorrow, or still be yesterday, where a date falls.
        $span = CalendarSpan::forEntity($entity, $today->subDays(self::LATE_FOR + 1), $today->addDays(LeadTime::STEPS[0] + 1))->withPrivileged();

        return array_values(array_filter(array_map(
            fn (CalendarEntry $entry): ?Candidate => $this->about($entity, $entry, $type),
            $this->calendar->between($span, $kinds),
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

                return ! $entry->handedIn && $left <= LeadTime::PRESSING && LeadTime::stepOf($left) === $data['step'];
            }
        }

        return false;
    }

    private function about(LegalEntity $entity, CalendarEntry $entry, string $type): ?Candidate
    {
        $told = self::TOLD[$entry->kind.':'.$entry->moment] ?? null;

        // Done, as somebody recorded it. Whether anything shows it is the evidence register's question.
        if ($told === null || $entry->on === null || $entry->handedIn) {
            return null;
        }

        $left = $this->daysLeft($entity, $entry);
        $step = LeadTime::stepOf($left);
        $passed = $step === LeadTime::PASSED;
        $isWork = $entry->standing === DateStanding::OURS;

        if ($step === null || $told[$passed ? 1 : 0] !== $type || ($isWork && $entry->holderId === null)) {
            return null;
        }

        $matter = 'legal_date:'.$entry->key().':'.$entry->on;

        return new Candidate(
            type: $type,
            companyId: $entry->companyId ?? (EntityBooks::verifiedCompanies($entity)[0] ?? null),
            dedupeKey: $matter.':'.$step,
            severity: self::severityOf($left, $isWork),
            title: self::title($entry, $left, 'en'),
            titleAr: self::title($entry, $left, 'ar'),
            body: self::body($entity, $entry, 'en'),
            bodyAr: self::body($entity, $entry, 'ar'),
            data: array_filter([
                'kind' => $entry->kind,
                'record_id' => $entry->id,
                'moment' => $entry->moment,
                'on' => $entry->on,
                'step' => $step,
                'days_remaining' => $left,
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
            // Taking it on ahead of the day answers the reminders and not the day itself passing unmet.
            matter: $passed ? $matter.':'.LeadTime::PASSED : $matter,
        );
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

    private static function body(LegalEntity $entity, CalendarEntry $entry, string $locale): string
    {
        $title = match (true) {
            $entry->namesSomebody || $entry->needs !== null => null,
            // One notice goes to everybody. Which tax it is for is read on the entity's own file by whoever may.
            $entry->namesATax => (string) __('legal_entities.a_tax_registration', [], $locale),
            default => $entry->title[$locale] ?? $entry->title['en'] ?? null,
        };
        $words = (string) __('monitoring.notice_about.'.($title === null ? 'unnamed' : 'named'), [
            'entity' => self::isolated($entity->displayName($locale)),
            'title' => self::isolated($title),
            'on' => PeriodName::day((string) $entry->on, $locale),
        ], $locale);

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
