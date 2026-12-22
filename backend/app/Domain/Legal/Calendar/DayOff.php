<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Worded;
use App\Models\Jurisdiction;
use App\Models\LegalObligation;

/**
 * What a day off does to a date a rule worked out, in words.
 *
 * A date moves only where the reviewed rule that dates it says so. Where the rule says nothing the
 * date stays where it is and somebody has to look, because laws differ on it and a guess in either
 * direction is a deadline nobody approved.
 */
final class DayOff
{
    public const MOVED_ON = 'moved_on';

    public const MOVED_BACK = 'moved_back';

    /** It is a day off, and the rule does not say what follows. */
    public const STAYS = 'stays';

    /** The rule moves it off a day off, and nobody can say whether this day is one. */
    public const MAY_MOVE = 'may_move';

    /** @var list<string> */
    public const ALL = [self::MOVED_ON, self::MOVED_BACK, self::STAYS, self::MAY_MOVE];

    public static function says(LegalObligation $duty, WorkingDay $day): ?string
    {
        $move = $duty->dueByVersion?->outcome['on_a_day_off'] ?? null;

        return match (true) {
            $duty->due_moved_from !== null => $move === RuleOutcome::PREVIOUS_WORKING_DAY ? self::MOVED_BACK : self::MOVED_ON,
            $move !== null && $day->state !== WorkingDay::WORKING => self::MAY_MOVE,
            $move === null && in_array($day->state, [WorkingDay::HOLIDAY, WorkingDay::WEEKEND], true) => self::STAYS,
            default => null,
        };
    }

    /**
     * The day a duty falls on as its own page tells it, or null where it falls on none.
     *
     * @return array<string, mixed>|null
     */
    public static function of(LegalObligation $duty, WorkingDays $days = new WorkingDays): ?array
    {
        $place = $duty->jurisdiction;

        if ($duty->due_on === null || $duty->due_rule_version_id === null || ! $place instanceof Jurisdiction) {
            return null;
        }

        $day = $days->dayIn($place, $duty->due_on->toDateString());
        $from = $duty->due_moved_from?->toDateString();

        return [
            'day' => self::named($day),
            'moved_from' => $from === null ? null : ['on' => $from, 'day' => self::named($days->dayIn($place, $from))],
            'says' => self::worded(self::says($duty, $day)),
        ];
    }

    /**
     * `needs_a_look` where the law was not asked what follows, which only a person can settle. A date
     * that may still move waits for that place's days off to be recorded, and is not certain until then.
     *
     * @return array{code: string, en: string, ar: string, needs_a_look: bool}|null
     */
    public static function worded(?string $said): ?array
    {
        return $said === null
            ? null
            : Worded::of('day_off', $said) + ['needs_a_look' => $said === self::STAYS];
    }

    /** @return array<string, mixed> */
    public static function named(WorkingDay $day): array
    {
        return Worded::of('working_day', $day->state) + ['holiday' => $day->holiday?->only(['name', 'name_ar'])];
    }
}
