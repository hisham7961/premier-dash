<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

/**
 * How long before a day somebody is told of it, and when they are asked about it again.
 *
 * A day ninety days off that is announced every morning is ninety notices, and a reader who has
 * learned to swipe those away swipes away the last one. So a day is told of as it crosses each step.
 * Once it has passed it is asked about the morning after, once a week for a month, and every thirty
 * days from then on, for as long as somebody still has something to do about it.
 */
final class LeadTime
{
    /** @var list<int> days left, the widest first */
    public const STEPS = [90, 60, 30, 14, 7, 3, 1, 0];

    public const PASSED = 'passed';

    /** Nobody has failed to act on a day three months off. From here on, silence is worth raising. */
    public const PRESSING = 14;

    /** How long a day that has passed is asked about every week, and how far apart the questions are after that. */
    private const WEEKLY_FOR = 28;

    private const THEN_EVERY = 30;

    /** The step a number of days left has reached, or null while the day is further off than any. */
    public static function stepOf(int $daysLeft): ?string
    {
        if ($daysLeft < 0) {
            $times = self::timesAsked(-$daysLeft);

            return $times === 0 ? self::PASSED : self::PASSED.':'.$times;
        }

        $within = array_filter(self::STEPS, static fn (int $step): bool => $daysLeft <= $step);

        return $within === [] ? null : (string) min($within);
    }

    /** How often a day that far behind was asked about before now. Not once in its first week. */
    public static function timesAsked(int $daysLate): int
    {
        return $daysLate <= self::WEEKLY_FOR
            ? intdiv(max(1, $daysLate) - 1, 7)
            : intdiv(self::WEEKLY_FOR, 7) + intdiv($daysLate - self::WEEKLY_FOR - 1, self::THEN_EVERY);
    }

    /** "today", "tomorrow" or "in 14 days", in either language. */
    public static function inWords(int $daysLeft, string $locale): string
    {
        return trans_choice('monitoring.when', $daysLeft, ['count' => $daysLeft], $locale);
    }
}
