<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/** Who has to look at a result, by what is at stake: the checks alone, another employee or a person, a person, or a qualified person. */
final class WhoLooks
{
    /** The words of `Terms::REVIEWS`, the least first. @var list<string> */
    public const LEVELS = ['checks', 'reviewer', 'person', 'qualified'];

    public static function stricter(?string $one, ?string $other): string
    {
        // A skill says `none` for what needs no look: nothing goes out without the checks.
        $at = static fn (?string $level): int => (int) array_search($level, self::LEVELS, true);

        return self::LEVELS[max($at($one), $at($other))];
    }

    /** The word the results know: whether nobody, somebody or somebody qualified has to be asked. */
    public static function asResultsSayIt(string $level): string
    {
        return match ($level) {
            'checks' => 'none',
            'qualified' => 'qualified',
            default => 'person',
        };
    }
}
