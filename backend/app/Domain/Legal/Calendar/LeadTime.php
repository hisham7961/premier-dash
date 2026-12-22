<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

/**
 * How long before a day somebody is told of it, and when they are told again.
 *
 * A day ninety days off that is announced every morning is ninety notices, and a reader who has
 * learned to swipe those away swipes away the last one. So a day is told of as it crosses each step,
 * once when it has passed, and then left to the calendar.
 */
final class LeadTime
{
    /** @var list<int> days left, the widest first */
    public const STEPS = [90, 60, 30, 14, 7, 3, 1, 0];

    public const PASSED = 'passed';

    /** Nobody has failed to act on a day three months off. From here on, silence is worth raising. */
    public const PRESSING = 14;

    /** The step a number of days left has reached, or null while the day is further off than any. */
    public static function stepOf(int $daysLeft): ?string
    {
        if ($daysLeft < 0) {
            return self::PASSED;
        }

        $within = array_filter(self::STEPS, static fn (int $step): bool => $daysLeft <= $step);

        return $within === [] ? null : (string) min($within);
    }

    /** "today", "tomorrow" or "in 14 days", in either language. */
    public static function inWords(int $daysLeft, string $locale): string
    {
        return trans_choice('monitoring.when', $daysLeft, ['count' => $daysLeft], $locale);
    }
}
