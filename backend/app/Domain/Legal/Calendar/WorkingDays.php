<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Models\Jurisdiction;
use App\Models\LegalHoliday;
use App\Models\LegalHolidayYear;
use Carbon\CarbonImmutable;

/**
 * Which days people work in a jurisdiction, from its recorded weekend and its recorded holidays.
 *
 * It answers a question about a day and moves no deadline. Whether a date that falls on a holiday
 * waits for the next working day is for the rule that set the date, and only some of them say.
 */
final class WorkingDays
{
    /** Longer than any run of holidays, so a mistake in a list cannot make the search endless. */
    private const LOOK_AHEAD = 45;

    /** @var array<int, array{weekend: ?list<int>, places: list<int>}> */
    private array $places = [];

    /** @var array<string, array{complete: bool, not_whole: list<array{id: int, name: string, name_ar: string}>, days: array<string, LegalHoliday>}> */
    private array $years = [];

    public function dayIn(Jurisdiction $jurisdiction, string $date): WorkingDay
    {
        $place = $this->places[(int) $jurisdiction->id] ??= self::placeOf($jurisdiction);
        $day = CarbonImmutable::parse($date);
        $year = $this->yearIn($place['places'], $day->year);
        $holiday = $year['days'][$day->toDateString()] ?? null;

        // A day on the list is a holiday whatever else is missing from the list.
        return match (true) {
            $holiday !== null => new WorkingDay($day->toDateString(), WorkingDay::HOLIDAY, $holiday),
            $place['weekend'] !== null && in_array($day->isoWeekday(), $place['weekend'], true) => new WorkingDay($day->toDateString(), WorkingDay::WEEKEND),
            $place['weekend'] === null || ! $year['complete'] => new WorkingDay($day->toDateString(), WorkingDay::UNKNOWN),
            default => new WorkingDay($day->toDateString(), WorkingDay::WORKING),
        };
    }

    /**
     * The first working day on or after a date, or the day at which nobody can say any more.
     *
     * @return array{on: ?string, coverage: 'known'|'unknown', passed_over: list<WorkingDay>}
     */
    public function nextWorkingDay(Jurisdiction $jurisdiction, string $date): array
    {
        return $this->firstWorkingDay($jurisdiction, $date, 1);
    }

    /**
     * The last working day on or before a date, or the day at which nobody can say any more.
     *
     * @return array{on: ?string, coverage: 'known'|'unknown', passed_over: list<WorkingDay>}
     */
    public function previousWorkingDay(Jurisdiction $jurisdiction, string $date): array
    {
        return $this->firstWorkingDay($jurisdiction, $date, -1);
    }

    /**
     * The day on which a number of working days after a date ends. The date itself is not counted.
     *
     * Counting stops at the first day nobody can place, and what is missing there is named. A day guessed
     * past it would be a deadline that is early by a weekend or late by a holiday.
     *
     * @return array{on: ?string, passed_over: list<WorkingDay>, missing: array{what: 'weekend'|'holidays', year: int}|null, not_whole?: list<array{id: int, name: string, name_ar: string}>}
     */
    public function after(Jurisdiction $jurisdiction, string $date, int $days): array
    {
        $passed = [];
        $counted = 0;
        $day = CarbonImmutable::parse($date);

        // A week has a working day at least, and no list has more holidays than a year has days.
        for ($i = $days * 7 + 366; $i > 0; $i--) {
            $day = $day->addDay();
            $found = $this->dayIn($jurisdiction, $day->toDateString());

            if ($found->state === WorkingDay::UNKNOWN) {
                break;
            }

            if ($found->state !== WorkingDay::WORKING) {
                $passed[] = $found;
            } elseif (++$counted === $days) {
                return ['on' => $found->on, 'passed_over' => $passed, 'missing' => null];
            }
        }

        return ['on' => null, 'passed_over' => $passed, 'missing' => [
            'what' => $this->places[(int) $jurisdiction->id]['weekend'] === null ? 'weekend' : 'holidays',
            'year' => $day->year,
        ], 'not_whole' => $this->yearIn($this->places[(int) $jurisdiction->id]['places'], $day->year)['not_whole']];
    }

    /** @return array{on: ?string, coverage: 'known'|'unknown', passed_over: list<WorkingDay>} */
    private function firstWorkingDay(Jurisdiction $jurisdiction, string $date, int $step): array
    {
        $passed = [];
        $day = CarbonImmutable::parse($date);

        for ($i = 0; $i < self::LOOK_AHEAD; $i++, $day = $day->addDays($step)) {
            $found = $this->dayIn($jurisdiction, $day->toDateString());

            if ($found->state === WorkingDay::WORKING) {
                return ['on' => $found->on, 'coverage' => 'known', 'passed_over' => $passed];
            }

            if ($found->state === WorkingDay::UNKNOWN) {
                break;
            }

            $passed[] = $found;
        }

        return ['on' => null, 'coverage' => 'unknown', 'passed_over' => $passed];
    }

    /** @return array{weekend: ?list<int>, places: list<int>} */
    private static function placeOf(Jurisdiction $jurisdiction): array
    {
        $weekend = null;
        $places = [];

        // The nearest place that states a weekend answers for the ones below it.
        foreach ($jurisdiction->lineage() as $step) {
            $places[] = (int) $step->id;
            $weekend ??= is_array($step->weekend_days) ? array_map(intval(...), $step->weekend_days) : null;
        }

        return ['weekend' => $weekend, 'places' => $places];
    }

    /**
     * The holidays of a year in a place and above it, and whether they are all of them:
     * {@see LegalHolidayYear::areWhole()}.
     *
     * @param  list<int>  $places
     * @return array{complete: bool, not_whole: list<array{id: int, name: string, name_ar: string}>, days: array<string, LegalHoliday>}
     */
    private function yearIn(array $places, int $year): array
    {
        return $this->years[implode(',', $places).':'.$year] ??= (static function () use ($places, $year): array {
            $lists = LegalHolidayYear::query()->with(['holidays', 'jurisdiction:id,name,name_ar'])
                ->whereIn('jurisdiction_id', $places)->where('year', $year)->get();

            return [
                'complete' => LegalHolidayYear::areWhole($lists) === true,
                'not_whole' => LegalHolidayYear::notWhole($lists),
                'days' => $lists->flatMap(static fn (LegalHolidayYear $list) => $list->holidays)
                    ->mapWithKeys(static fn (LegalHoliday $holiday): array => [$holiday->observed_on->toDateString() => $holiday])
                    ->all(),
            ];
        })();
    }
}
