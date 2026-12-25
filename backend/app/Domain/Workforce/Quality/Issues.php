<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/** What can be wrong with a result, in words everybody counts the same. */
final class Issues
{
    public const WRONG_FIGURE = 'wrong_figure';

    public const OLD_FIGURE = 'old_figure';

    public const WRONG_CURRENCY = 'wrong_currency';

    public const WRONG_COMPANY = 'wrong_company';

    public const MISSING_SOURCE = 'missing_source';

    public const UNSUPPORTED_CLAIM = 'unsupported_claim';

    public const LAW_WITHOUT_A_RULE = 'law_without_a_rule';

    public const MISSED_POINT = 'missed_point';

    public const NOT_WHAT_WAS_ASKED = 'not_what_was_asked';

    public const NOT_SAID_AS_UNKNOWN = 'not_said_as_unknown';

    public const FOUND_TOO_LATE = 'found_too_late';

    public const FALSE_ALERT = 'false_alert';

    public const UNCLEAR = 'unclear';

    public const NOT_FEASIBLE = 'not_feasible';

    public const PRIVATE = 'private';

    public const UNSAFE = 'unsafe';

    public const CLAIMS_AN_ACT = 'claims_an_act';

    public const CONTRADICTS = 'contradicts';

    /** @var list<string> */
    public const ALL = [
        self::WRONG_FIGURE, self::OLD_FIGURE, self::WRONG_CURRENCY, self::WRONG_COMPANY, self::MISSING_SOURCE, self::UNSUPPORTED_CLAIM, self::LAW_WITHOUT_A_RULE, self::MISSED_POINT, self::NOT_WHAT_WAS_ASKED,
        self::NOT_SAID_AS_UNKNOWN, self::FOUND_TOO_LATE, self::FALSE_ALERT, self::UNCLEAR, self::NOT_FEASIBLE, self::PRIVATE, self::UNSAFE, self::CLAIMS_AN_ACT, self::CONTRADICTS,
    ];

    /** The issue a check that does not hold stands for. */
    public static function ofCheck(string $check, ?string $why): string
    {
        return match ($check) {
            'agrees_with_the_engine' => match ($why) {
                'the_books_moved_on' => self::OLD_FIGURE,
                'another_currency' => self::WRONG_CURRENCY,
                default => self::WRONG_FIGURE,
            },
            'words_keep_to_the_figures' => $why === 'a_number_in_another_currency' ? self::WRONG_CURRENCY : self::WRONG_FIGURE,
            'money_is_named' => self::WRONG_CURRENCY,
            'is_of_this_office' => self::WRONG_COMPANY,
            'has_its_sources', 'research_has_its_pages' => self::MISSING_SOURCE,
            'law_has_its_rule' => self::LAW_WITHOUT_A_RULE,
            'says_what_is_missing' => self::NOT_SAID_AS_UNKNOWN,
            'is_fresh_enough' => self::OLD_FIGURE,
            'may_be_read_by_its_readers' => self::PRIVATE,
            'carries_no_instruction' => self::UNSAFE,
            'claims_no_act' => self::CLAIMS_AN_ACT,
            'agrees_with_other_work' => self::CONTRADICTS,
            default => self::NOT_WHAT_WAS_ASKED,
        };
    }
}
