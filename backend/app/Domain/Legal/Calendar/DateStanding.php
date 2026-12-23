<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar;

use App\Domain\Legal\Monitoring\RuleProvenance;

/**
 * How far a date on the calendar can be relied on.
 *
 * A date is confirmed only by a text a person read or a paper a person checked. One that somebody
 * typed is recorded, and one whose source has moved, gone quiet or was never checked is not certain:
 * it is still shown, because leaving it out would hide it, and it says so.
 */
final class DateStanding
{
    public const CONFIRMED = 'confirmed';

    public const RECORDED = 'recorded';

    public const UNCERTAIN = 'uncertain';

    /** The team's own date. Missing it breaks no rule. */
    public const OURS = 'ours';

    /** There is no date, and there should be one. */
    public const NOT_WORKED_OUT = 'not_worked_out';

    /** @var list<string> */
    public const ALL = [self::CONFIRMED, self::RECORDED, self::UNCERTAIN, self::OURS, self::NOT_WORKED_OUT];

    /**
     * What a date worked out from a rule version rests on.
     *
     * @param  array<string, mixed>|null  $trust  that version's entry from `RuleProvenance::of()`
     * @return array{0: string, 1: string}
     */
    public static function underARule(?array $trust): array
    {
        if ($trust === null) {
            return [self::RECORDED, 'typed_by_a_person'];
        }

        return match (true) {
            $trust['verification']['code'] === RuleProvenance::NO_LONGER_STANDS => [self::UNCERTAIN, 'its_text_no_longer_stands'],
            (bool) $trust['has_undecided_change'] => [self::UNCERTAIN, 'its_text_has_changed'],
            (bool) $trust['is_stale'] => [self::UNCERTAIN, 'its_source_was_not_read_in_time'],
            $trust['verification']['code'] === 'disputed' => [self::UNCERTAIN, 'its_text_is_disputed'],
            $trust['verification']['code'] === 'human_verified' => [self::CONFIRMED, 'a_rule_somebody_checked'],
            $trust['verification']['code'] === 'machine_checked' => [self::RECORDED, 'a_rule_only_a_machine_checked'],
            $trust['verification']['code'] === RuleProvenance::NO_OFFICIAL_PLACE => [self::UNCERTAIN, 'its_text_names_no_official_place'],
            default => [self::UNCERTAIN, 'nobody_checked_its_text'],
        };
    }
}
