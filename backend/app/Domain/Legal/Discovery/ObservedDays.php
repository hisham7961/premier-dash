<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Support\Reading\DatesInText;
use App\Domain\Support\Reading\Folded;

/**
 * The day a text says it takes effect, with the words that say so.
 *
 * Kept only where the text names one day beside such words. Two different days, or a day that could be read as
 * two, is a question for a person and not a day.
 */
final readonly class ObservedDays
{
    public const SEVERAL = 'several_days';

    public const DAY_OR_MONTH = 'day_or_month';

    private const SAYS_IT = '/(?:effective (?:from|as of|on|date)|(?:come|comes|enter|enters)\s+into\s+(?:force|effect)|in force (?:from|as of|on)|with effect from|takes? effect (?:from|on)'
        .'|(?:يعمل|العمل) به(?:ا|ذا)?|يسري|تسري|نافذا?|تاريخ (?:السريان|النفاذ)|دخول\p{L}* حيز (?:النفاذ|التنفيذ))/ui';

    /** Letters between the words and the day they speak of. */
    private const WITHIN = 90;

    private function __construct(public ?string $day, public ?string $quote, public ?string $doubt) {}

    public static function in(?string $words): self
    {
        $found = [];
        $doubt = null;

        foreach (preg_split('/\R+|(?<=[.؛;])\s+/u', (string) $words) ?: [] as $sentence) {
            $folded = Folded::text($sentence);

            if (preg_match(self::SAYS_IT, $folded, $said, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $date = DatesInText::first(mb_strcut($folded, $said[0][1], self::WITHIN * 2));

            if ($date === null || $date['at'] > strlen($said[0][0]) + self::WITHIN) {
                continue;
            }

            $doubt ??= $date['ambiguous'] ? self::DAY_OR_MONTH : null;
            $found[$date['date']] ??= mb_substr(trim($sentence), 0, 400);
        }

        return match (true) {
            count($found) > 1 => new self(null, null, self::SEVERAL),
            $doubt !== null => new self(null, null, $doubt),
            default => new self(array_key_first($found), $found === [] ? null : reset($found), null),
        };
    }
}
