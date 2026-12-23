<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Calendar\WorkingDay;
use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The day a letter has to be answered by, and where today stands against it.
 *
 * A deadline is a day in a place. Everything here compares days in the zone the letter names, so
 * that a letter due today in one country is not already late in another, and the countdown on the
 * page, the severity and the filter of the inbox give one answer.
 */
final class ResponseDeadline
{
    public const DUE = 'due';

    public const OVERDUE = 'overdue';

    /** We have answered. Whatever date the letter still carries, there is none left to miss. */
    public const ANSWERED = 'answered';

    /** A day was read off the letter and nobody has confirmed it. Nothing is counted from it. */
    public const UNCONFIRMED = 'unconfirmed';

    /** The letter gives a period and no day has been worked out. */
    public const NOT_COUNTED = 'not_counted';

    /** A reader looked and found no deadline. Nobody has confirmed that there is none. */
    public const NONE_FOUND = 'none_found';

    /** Somebody read the letter and says it states none. */
    public const NONE_STATED = 'none_stated';

    public const NOT_READ = 'not_read';

    /** The matter is closed. */
    public const CLOSED = 'closed';

    /** Our own letter. Nobody has to answer it by a day that is recorded here. */
    public const NOT_OURS = 'not_ours';

    /** @var list<string> */
    public const POSITIONS = [
        self::OVERDUE, self::DUE, self::UNCONFIRMED, self::NOT_COUNTED, self::NOT_READ,
        self::NONE_FOUND, self::NONE_STATED, self::ANSWERED, self::CLOSED, self::NOT_OURS,
    ];

    /** The positions in which somebody still has to find out by when. @var list<string> */
    public const OPEN_QUESTIONS = [self::UNCONFIRMED, self::NOT_COUNTED, self::NOT_READ, self::NONE_FOUND];

    /**
     * A period turned into a day, or kept as a period where it cannot honestly be one.
     *
     * The day the period runs from is not counted, so thirty days from the 1st end on the 31st.
     *
     * Working days are those of the place the letter comes from, by the weekend and the official holidays
     * on record there. Where either is missing no day is given, and {@see counting()} says which. A
     * letter that says only "days" is counted in calendar days, which can only give a day that is early
     * and never one that is late, and is marked as unsure.
     *
     * @return array<string, mixed> the columns of the letter that say how the deadline was reached
     */
    public static function fromPeriod(
        int $days,
        string $dayType,
        string $runsFrom,
        ?string $receivedOn,
        ?string $issuedOn,
        string $zone,
        ?int $jurisdictionId = null,
        WorkingDays $calendar = new WorkingDays,
    ): array {
        $period = [
            'response_period_days' => $days,
            'response_period_day_type' => $dayType,
            'response_period_runs_from' => $runsFrom,
        ];

        $from = match ($runsFrom) {
            'receipt' => $receivedOn,
            'issue' => $issuedOn,
            default => null,
        };

        $ends = match (true) {
            $from === null => null,
            $dayType === 'working' => self::endOf($jurisdictionId, substr($from, 0, 10), $days, $calendar)['on'],
            default => CarbonImmutable::parse(substr($from, 0, 10))->addDays($days)->toDateString(),
        };

        return $period + ($ends === null ? ['response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_COUNTED] : [
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_COMPUTED,
            'response_due_at' => CarbonImmutable::parse($ends, $zone)->startOfDay(),
            'response_due_zone' => $zone,
        ]);
    }

    /**
     * How a period in working days is counted by what is on record today: the days off it passes over, and
     * the day it ends on, or what is missing before anybody can say.
     *
     * Null for a letter that gives no such period, or whose first day is not known.
     *
     * @return array{ends_on: ?string, weekend_days: int, holidays: list<array{on: string, name: string, name_ar: string}>, missing: array{what: string, year: ?int}|null, not_whole: list<array{id: int, name: string, name_ar: string}>}|null
     */
    public static function counting(LegalCorrespondence $letter, WorkingDays $calendar = new WorkingDays): ?array
    {
        $from = self::runsFrom($letter);

        if ($from === null || $letter->response_period_days === null || $letter->response_period_day_type !== 'working') {
            return null;
        }

        $place = $letter->jurisdiction_id === null ? null : (int) $letter->jurisdiction_id;
        $found = self::endOf($place, $from, (int) $letter->response_period_days, $calendar);
        $holidays = array_filter($found['passed_over'], static fn (WorkingDay $day): bool => $day->holiday !== null);

        return [
            'ends_on' => $found['on'],
            'weekend_days' => count($found['passed_over']) - count($holidays),
            'holidays' => array_values(array_map(static fn (WorkingDay $day): array => [
                'on' => $day->on, 'name' => (string) $day->holiday?->name, 'name_ar' => (string) $day->holiday?->name_ar,
            ], $holidays)),
            'missing' => $found['missing'],
            // Whose list is known not to hold every holiday, which can be that of a place above the letter's own.
            'not_whole' => $found['not_whole'] ?? [],
        ];
    }

    /** @return array{on: ?string, passed_over: list<WorkingDay>, missing: array{what: string, year: ?int}|null, not_whole?: list<array{id: int, name: string, name_ar: string}>} */
    private static function endOf(?int $jurisdictionId, string $from, int $days, WorkingDays $calendar): array
    {
        $place = $jurisdictionId === null ? null : Jurisdiction::query()->find($jurisdictionId);

        return $place instanceof Jurisdiction
            ? $calendar->after($place, $from, $days)
            : ['on' => null, 'passed_over' => [], 'missing' => ['what' => 'place', 'year' => null]];
    }

    /** The day a letter's own period runs from, where it says one and that day is on record. */
    private static function runsFrom(LegalCorrespondence $letter): ?string
    {
        return match ((string) $letter->response_period_runs_from) {
            'receipt' => $letter->received_on?->toDateString(),
            'issue' => $letter->issued_on?->toDateString(),
            default => null,
        };
    }

    /** Whole days from today to the day it is due, both in the letter's own zone. Negative once past. */
    public static function daysLeft(LegalCorrespondence $letter, ?CarbonImmutable $now = null): ?int
    {
        $due = $letter->responseDueOn();

        if ($due === null) {
            return null;
        }

        $zone = (string) $letter->response_due_zone;
        $today = ($now ?? CarbonImmutable::now())->setTimezone($zone)->startOfDay();

        return (int) $today->diffInDays(CarbonImmutable::parse($due, $zone)->startOfDay(), false);
    }

    /**
     * @return array{position: string, on: ?string, zone: ?string, days_remaining: Metric, counted: array<string, mixed>|null}
     */
    public static function of(LegalCorrespondence $letter, bool $answered, ?CarbonImmutable $now = null, WorkingDays $calendar = new WorkingDays): array
    {
        $left = self::daysLeft($letter, $now);
        $position = self::position($letter, $answered, $left);

        return [
            'position' => $position,
            'on' => $letter->responseDueOn(),
            'zone' => $letter->response_due_zone,
            'days_remaining' => self::remaining($position, $left, $letter),
            'counted' => $letter->response_period_days === null ? null : [
                'days' => (int) $letter->response_period_days,
                'day_type' => (string) $letter->response_period_day_type,
                'runs_from' => (string) $letter->response_period_runs_from,
                'from' => self::runsFrom($letter),
                'working' => self::counting($letter, $calendar),
            ],
        ];
    }

    /**
     * Narrow a query to the letters standing in one position, which is the position a row shows.
     *
     * @param  Builder<LegalCorrespondence>  $query
     * @return Builder<LegalCorrespondence>
     */
    public static function standing(Builder $query, string $position, ?CarbonImmutable $now = null): Builder
    {
        if ($position === self::NOT_OURS) {
            return $query->where('direction', CorrespondenceVocabulary::OUTGOING);
        }

        $query->where('legal_correspondence.direction', CorrespondenceVocabulary::INCOMING);

        if ($position === self::ANSWERED) {
            return $query->answered();
        }

        $query->whereNot(static fn (Builder $either): Builder => $either->answered());

        if ($position === self::CLOSED) {
            return $query->whereIn('state', CorrespondenceVocabulary::TERMINAL);
        }

        $query->live();
        $today = '(?::timestamptz AT TIME ZONE legal_correspondence.response_due_zone)::date';
        $moment = ($now ?? CarbonImmutable::now())->toIso8601String();

        return match ($position) {
            self::UNCONFIRMED => $query->whereNotNull('response_due_at')->whereNull('response_due_reviewed_at'),
            self::OVERDUE => $query->whereNotNull('response_due_at')->whereNotNull('response_due_reviewed_at')
                ->whereRaw(LegalCorrespondence::DUE_ON.' < '.$today, [$moment]),
            self::DUE => $query->whereNotNull('response_due_at')->whereNotNull('response_due_reviewed_at')
                ->whereRaw(LegalCorrespondence::DUE_ON.' >= '.$today, [$moment]),
            self::NOT_COUNTED => $query->where('response_due_state', CorrespondenceVocabulary::DEADLINE_NOT_COUNTED),
            self::NONE_FOUND => $query->where('response_due_state', CorrespondenceVocabulary::DEADLINE_UNKNOWN)->whereNull('response_due_reviewed_at'),
            self::NONE_STATED => $query->where('response_due_state', CorrespondenceVocabulary::DEADLINE_UNKNOWN)->whereNotNull('response_due_reviewed_at'),
            self::NOT_READ => $query->where('response_due_state', CorrespondenceVocabulary::DEADLINE_NOT_READ),
            default => $query->whereRaw('false'),
        };
    }

    private static function position(LegalCorrespondence $letter, bool $answered, ?int $left): string
    {
        return match (true) {
            $letter->isOutgoing() => self::NOT_OURS,
            $answered => self::ANSWERED,
            $letter->isTerminal() => self::CLOSED,
            $left !== null && ! $letter->deadlineIsActionable() => self::UNCONFIRMED,
            $left !== null => $left < 0 ? self::OVERDUE : self::DUE,
            (string) $letter->response_due_state === CorrespondenceVocabulary::DEADLINE_NOT_COUNTED => self::NOT_COUNTED,
            (string) $letter->response_due_state === CorrespondenceVocabulary::DEADLINE_UNKNOWN => $letter->deadlineIsSettled()
                ? self::NONE_STATED
                : self::NONE_FOUND,
            default => self::NOT_READ,
        };
    }

    private static function remaining(string $position, ?int $left, LegalCorrespondence $letter): Metric
    {
        [$reason, $en, $ar] = match ($position) {
            self::DUE, self::OVERDUE => [null, '', ''],
            self::UNCONFIRMED => [
                Unavailable::NOT_YET_MEASURED,
                'This day was read off the letter and is waiting for somebody to confirm it.',
                'قُرئ هذا اليوم من الرسالة وينتظر من يؤكده.',
            ],
            self::NOT_COUNTED => [
                Unavailable::NOT_YET_MEASURED,
                'The letter gives a period, and the day it ends on has not been worked out.',
                'تذكر الرسالة مدة، ولم يُحدَّد بعد اليوم الذي تنتهي فيه.',
            ],
            self::NOT_READ => [
                Unavailable::NOT_YET_MEASURED,
                'Nobody has read the letter for a deadline yet.',
                'لم يقرأ أحد الرسالة بعد لمعرفة موعد الرد.',
            ],
            self::NONE_FOUND => [
                Unavailable::NO_ACTIVITY,
                'No deadline was found in the letter. Read it and say whether it gives one.',
                'لم يُعثر على موعد للرد في الرسالة. اقرأها وبيّن هل تذكر موعداً.',
            ],
            self::NONE_STATED => [
                Unavailable::NO_ACTIVITY,
                'The letter states no deadline.',
                'لا تذكر الرسالة موعداً للرد.',
            ],
            self::ANSWERED => [
                Unavailable::NO_ACTIVITY,
                'This letter has been answered.',
                'تم الرد على هذه الرسالة.',
            ],
            default => [
                Unavailable::NO_ACTIVITY,
                'No answer is due on this letter.',
                'لا يستحق على هذه الرسالة رد.',
            ],
        };

        return $reason === null
            ? Metric::ok((int) $left, ['zone' => (string) $letter->response_due_zone])
            : Metric::unavailable($reason, $en, [], $ar);
    }
}
