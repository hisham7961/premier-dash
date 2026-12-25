<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use Carbon\CarbonImmutable;

/**
 * How often, at which hour and on whose clock. It says when the next time is and works out nothing else.
 *
 * Everything is reckoned in hours of the wall and becomes a moment at the end, so eight in the morning stays eight
 * when the clocks change. An hour that a day leaves out comes as soon as the clock goes on, and an hour that a day
 * has twice counts once.
 */
final readonly class Cadence
{
    /** Longer than from any time to the next one, with a weekend and quiet hours between. */
    private const DAYS_AHEAD = 100;

    /**
     * @param  int|null  $on  the day of the week from Monday, or of the month; of a quarter that of its first month
     * @param  list<int>  $offDays  the weekend of the place, as somebody recorded it. None: every day is one of work
     * @param  array{0: string, 1: string}|null  $quiet  between these hours nothing begins; what falls into them comes when they are over
     */
    public function __construct(public string $every, public string $at, public ?int $on, public string $zone, public array $offDays = [], public ?array $quiet = null, public ?string $fromOn = null) {}

    /** The first time after this moment, and of a later day than the last one it is known to have had. */
    public function after(\DateTimeInterface $moment, ?string $lastSlot = null): CarbonImmutable
    {
        $moment = CarbonImmutable::instance($moment);
        // One day back: quiet hours may put yesterday's time into this morning.
        $day = $moment->setTimezone($this->zone)->startOfDay()->subDay();

        if ($this->fromOn !== null && $this->fromOn > $day->toDateString()) {
            $day = CarbonImmutable::parse($this->fromOn, $this->zone);
        }

        for ($i = 0; $i <= self::DAYS_AHEAD; $i++, $day = $day->addDay()) {
            if ($day->toDateString() > (string) $lastSlot && $this->isADay($day) && ($time = $this->timeOn($day))->greaterThan($moment)) {
                return $time->utc();
            }
        }

        throw new \LogicException('A rhythm has a next time.');
    }

    /** The last time that is not after this moment, from one that is known to be a time. */
    public function lastUntil(\DateTimeInterface $known, \DateTimeInterface $moment): CarbonImmutable
    {
        $last = CarbonImmutable::instance($known);

        while (($next = $this->after($last))->lessThanOrEqualTo($moment)) {
            $last = $next;
        }

        return $last->utc();
    }

    /** How many times there were after the first and until the second. */
    public function between(\DateTimeInterface $first, \DateTimeInterface $second): int
    {
        for ($count = 0, $at = CarbonImmutable::instance($first); ($at = $this->after($at))->lessThanOrEqualTo($second); $count++);

        return $count;
    }

    /**
     * What one time is called: the day it belongs to, on the clock of the office. What the quiet hours of a night put
     * into the morning belongs to the evening it was set for.
     */
    public function slot(\DateTimeInterface $time): string
    {
        $day = CarbonImmutable::instance($time)->setTimezone($this->zone)->startOfDay();
        $before = $day->subDay();

        return ($this->isADay($before) && $this->timeOn($before)->equalTo($time) ? $before : $day)->toDateString();
    }

    /** Until when a time that was missed is still worth making up. That of a day is over with its day. */
    public function makesSenseUntil(CarbonImmutable $time): CarbonImmutable
    {
        $until = $time->addHours((int) config('premier.workforce.schedules.worth_hours')[$this->every]);
        $end = $time->setTimezone($this->zone)->addDay()->startOfDay();

        return (in_array($this->every, ['day', 'workday'], true) && $end->lessThan($until) ? $end : $until)->utc();
    }

    /** @param  array{0: string, 1: string}|null  $quiet */
    public static function isQuiet(?array $quiet, CarbonImmutable $local): bool
    {
        $hour = $local->format('H:i');

        return $quiet !== null && ($quiet[0] < $quiet[1] ? $hour >= $quiet[0] && $hour < $quiet[1] : $hour >= $quiet[0] || $hour < $quiet[1]);
    }

    private function isADay(CarbonImmutable $day): bool
    {
        return match ($this->every) {
            'day' => true,
            'workday' => ! in_array($day->isoWeekday(), $this->offDays, true),
            'week' => $day->isoWeekday() === $this->on,
            'month' => $day->day === $this->on,
            'quarter' => $day->day === $this->on && $day->month % 3 === 1,
        };
    }

    private function timeOn(CarbonImmutable $day): CarbonImmutable
    {
        $time = $day->setTimeFromTimeString($this->at);

        if (! self::isQuiet($this->quiet, $time)) {
            return $time;
        }

        $over = $time->setTimeFromTimeString($this->quiet[1]);

        return $over->greaterThan($time) ? $over : $day->addDay()->setTimeFromTimeString($this->quiet[1]);
    }
}
