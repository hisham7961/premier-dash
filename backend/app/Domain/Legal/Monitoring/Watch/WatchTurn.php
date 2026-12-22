<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Recurrence;
use Carbon\CarbonImmutable;

/**
 * One turn of one rhythm: what it is called, and the stretch it looks back over.
 *
 * The stretch is the last whole period that ended, so a weekly look reads the week that closed and not
 * the two days of this one. Being late moves neither the name nor the stretch.
 */
final readonly class WatchTurn
{
    /**
     * On how many days from its first a turn is offered. One missed morning is then not a missed
     * quarter, and a turn already taken makes the rest of them do nothing.
     *
     * @var array<string, int>
     */
    public const OFFERED_FOR = [
        Recurrence::DAILY => 1,
        Recurrence::WEEKLY => 3,
        Recurrence::MONTHLY => 3,
        Recurrence::QUARTERLY => 5,
        Recurrence::ANNUAL => 7,
    ];

    private function __construct(
        public string $cadence,
        public string $slot,
        public string $from,
        public string $to,
        private CarbonImmutable $opens,
        private CarbonImmutable $opensNext,
    ) {}

    public static function at(string $cadence, CarbonImmutable $now): self
    {
        $today = $now->startOfDay();

        [$opens, $before, $next] = match ($cadence) {
            // The owner's week, which in Kuwait opens on a Saturday. A pass that assumed Monday
            // would cut every week in two.
            Recurrence::WEEKLY => [$week = $today->startOfWeek(BusinessTime::weekStartsOn()), $week->subWeek(), $week->addWeek()],
            Recurrence::MONTHLY => [$month = $today->startOfMonth(), $month->subMonth(), $month->addMonth()],
            Recurrence::QUARTERLY => [$quarter = $today->startOfQuarter(), $quarter->subMonths(3), $quarter->addMonths(3)],
            Recurrence::ANNUAL => [$year = $today->startOfYear(), $year->subYear(), $year->addYear()],
            default => [$today, $today->subDay(), $today->addDay()],
        };

        return new self(
            $cadence,
            // Named by its first day: an ISO week number turns over on Monday, in the middle of it.
            $cadence === Recurrence::WEEKLY ? 'week-'.$opens->toDateString() : Recurrence::slot($cadence, $opens),
            $before->toDateString(),
            $opens->subDay()->toDateString(),
            $opens,
            $next,
        );
    }

    /**
     * The next day on which something of this rhythm is looked at.
     *
     * A turn that was taken, or whose days have passed, gives way to the next one: nothing here
     * promises a look that the schedule will not make.
     */
    public function nextOn(CarbonImmutable $now, bool $taken): string
    {
        $tomorrow = $now->startOfDay()->addDay();
        $stillOffered = ! $taken && $tomorrow->lessThan($this->opens->addDays(self::OFFERED_FOR[$this->cadence]));

        return ($stillOffered ? $tomorrow : $this->opensNext)->toDateString();
    }
}
