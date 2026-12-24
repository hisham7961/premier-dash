<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Intelligence\Grain;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The briefs there are and which days each is about.
 *
 * A brief is about days that are over. What happens today is told by a brief of its own where it is grave, and
 * by what waits, which is asked at the moment somebody looks.
 */
final class BriefKinds
{
    public const DAILY = Recurrence::DAILY;

    public const WEEKLY = Recurrence::WEEKLY;

    public const MONTHLY = Recurrence::MONTHLY;

    public const QUARTERLY = Recurrence::QUARTERLY;

    public const ANNUAL = Recurrence::ANNUAL;

    /** Something grave happened. It has no rhythm. */
    public const EVENT = 'event';

    public const WITH_A_RHYTHM = [self::DAILY, self::WEEKLY, self::MONTHLY, self::QUARTERLY, self::ANNUAL];

    public const ALL = [...self::WITH_A_RHYTHM, self::EVENT];

    /** When the brief of the company itself is written, on the clock of the company. */
    public const HOUR_OF_THE_COMPANY = 5;

    /** The days a brief tells about that is written on this day. */
    public static function days(string $kind, CarbonImmutable $day): DateRange
    {
        $month = $day->startOfMonth();

        [$from, $to] = match ($kind) {
            self::DAILY => [$day->subDay(), $day->subDay()],
            self::WEEKLY => [$day->subDays(7), $day->subDay()],
            self::MONTHLY => [$month->subMonth(), $month->subDay()],
            self::QUARTERLY => [$day->startOfQuarter()->subMonths(3), $day->startOfQuarter()->subDay()],
            self::ANNUAL => [$day->startOfYear()->subYear(), $day->startOfYear()->subDay()],
            default => throw new InvalidArgumentException("A brief '{$kind}' has no rhythm."),
        };

        return DateRange::of($from->toDateString(), $to->toDateString());
    }

    /** What the days are laid beside: the same weekday a week ago, or the same span before. */
    public static function before(DateRange $days): DateRange
    {
        $isWholeMonths = $days->start->day === 1 && $days->end->isSameDay($days->end->endOfMonth());

        if ($isWholeMonths) {
            $months = ($days->end->year - $days->start->year) * 12 + $days->end->month - $days->start->month + 1;

            return DateRange::of($days->start->subMonthsNoOverflow($months)->toDateString(), $days->start->subDay()->toDateString());
        }

        $back = $days->days() === 1 ? 7 : $days->days();

        return DateRange::of($days->start->subDays($back)->toDateString(), $days->end->subDays($back)->toDateString());
    }

    /** @return array{0: string, 1: DateRange} the grain of the lines that are drawn under a brief, and the days they go over */
    public static function lines(string $kind, DateRange $days): array
    {
        $months = static fn (int $many): DateRange => DateRange::of($days->end->startOfMonth()->subMonths($many - 1)->toDateString(), $days->end->toDateString());

        return match ($kind) {
            self::MONTHLY => [Grain::MONTH, $months(12)],
            self::QUARTERLY => [Grain::MONTH, $months(24)],
            self::ANNUAL => [Grain::MONTH, $months(36)],
            self::WEEKLY => [Grain::DAY, DateRange::of($days->end->subDays(55)->toDateString(), $days->end->toDateString())],
            default => [Grain::DAY, DateRange::of($days->end->subDays(29)->toDateString(), $days->end->toDateString())],
        };
    }

    public static function slot(DateRange $days): string
    {
        return $days->startDate().'_'.$days->endDate();
    }

    /**
     * When the company itself has a brief written, whatever anybody asked for.
     *
     * @return array{hour: int, weekday: int|null, day: int|null, month: int|null}
     */
    public static function rhythmOfTheCompany(string $kind): array
    {
        return [
            'hour' => self::HOUR_OF_THE_COMPANY,
            'weekday' => $kind === self::WEEKLY ? BusinessTime::weekStartsOn() : null,
            'day' => in_array($kind, [self::MONTHLY, self::QUARTERLY, self::ANNUAL], true) ? 1 : null,
            'month' => in_array($kind, [self::QUARTERLY, self::ANNUAL], true) ? 1 : null,
        ];
    }

    public static function named(string $kind): Said
    {
        return Said::of('strategy_office.kinds.'.$kind);
    }
}
