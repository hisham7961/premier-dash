<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

/**
 * Amounts a text gives in words, in English and in Arabic, put into digits: "forty thousand dinars" and
 * "أربعون ألف دينار" are read as 40,000 beside the currency they stand with, and are then held to what was
 * measured as any other figure is.
 *
 * It reads what has one meaning only. A number that merely counts ("three branches"), a range, a share of something
 * and a phrase that breaks the grammar of numbers stay as they are.
 */
final class AmountsInWords
{
    private const EN = [
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12,
        'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19, 'twenty' => 20, 'thirty' => 30, 'forty' => 40,
        'fourty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90,
    ];

    private const EN_SCALES = ['thousand' => 1_000, 'million' => 1_000_000, 'billion' => 1_000_000_000, 'trillion' => 1_000_000_000_000];

    /** Folded as {@see LegalClaims::fold()} does. */
    private const AR_UNITS = '/^(?:(واحده?|احد|احدي)|(اثن(?:ان|ين|ا|ي)|اثنت(?:ان|ين|ا|ي))|(ثلاثه?)|(اربعه?)|(خمسه?)|(سته?)|(سبعه?)|(ثمان(?:يه|ي)?)|(تسعه?)|(عشره?))$/u';

    private const AR_TENS = '/^(?:(x)|(عشر)|(ثلاث)|(اربع)|(خمس)|(ست)|(سبع)|(ثمان)|(تسع))(?:ون|ين)$/u';

    private const AR_HUNDRED = '(?:مئه|مائه|ميه)';

    private const AR_HUNDREDS = '/^(?:(x)|(x)|(ثلاث)|(اربع)|(خمس)|(ست)|(سبع)|(ثمان[ي]?)|(تسع))'.self::AR_HUNDRED.'$/u';

    private const AR_SCALES = ['الف|الاف' => 1_000, 'مليون|ملايين' => 1_000_000, 'مليار|مليارات|بليون|بلايين' => 1_000_000_000, 'تريليون|ترليون|تريليونات' => 1_000_000_000_000];

    /** What makes an amount of a number: a currency or a share, by the words {@see FigureCheck} knows as well. */
    private const UNITS = '/^(?:dinars?|dollars?|euros?|riyals?|rials?|dirhams?|percent|(?:ال)?(?:دينار|دينارا|دنانير|دولار|دولارا|دولارات|يورو|جنيه|جنيها|جنيهات|ريال|ريالا|ريالات|درهم|درهما|دراهم)|بالمئه|بالمائه)$/u';

    private const CODES = '/^(?:KWD|BHD|OMR|SAR|AED|QAR|USD|EUR|GBP|JOD|EGP)$/';

    /** What is written onto the front of a number, longest first. */
    private const ONTO_IT = '[وف]?(?:[بك]?ال|لل|[بلك])|[وف]';

    private const JOINS = ['and', 'or', 'to', 'الي', 'او', 'حتي'];

    /** The parts of a larger one that make another number of it than its words alone. */
    private const PARTS = '/^و?(?:point|half|quarters?|thirds?|فاصله|نصف|ربع|ارباع|ثلث|ثلث(?:ا|ي|ان|ين))$/u';

    /** The same text with the amounts it gives in words in digits. */
    public static function inDigits(string $text): string
    {
        // Most texts hold none of them, and then nothing is taken apart.
        if (preg_match('/\p{L}/u', $text) !== 1) {
            return $text;
        }

        preg_match_all('/\p{L}[\p{L}\p{M}\x{0640}]*/u', $text, $found, PREG_OFFSET_CAPTURE);
        $words = array_map(static fn (array $one): array => [LegalClaims::fold($one[0]), $one[1], $one[1] + strlen($one[0]), $one[0]], $found[0]);
        $written = '';
        $done = 0;

        for ($at = 0, $many = count($words); $at < $many; $at++) {
            $read = self::readAt($text, $words, $at);

            if ($read === null) {
                continue;
            }

            [$value, $next, $from] = $read;
            $written .= substr($text, $done, $from - $done).rtrim(rtrim(number_format($value, 3), '0'), '.');
            $done = $words[$next - 1][2];
            $at = $next - 1;
        }

        return $done === 0 ? $text : $written.substr($text, $done);
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3: string}>  $words
     * @return array{0: float, 1: int, 2: int}|null the amount, the word behind it and where it begins
     */
    private static function readAt(string $text, array $words, int $at): ?array
    {
        $from = $words[$at][1];
        $read = self::english($text, $words, $at);

        if ($read === null) {
            [$word, $letters] = self::withoutPrefix($words[$at]);

            if ($word === null) {
                return null;
            }

            $from += $letters;
            $read = self::arabic($text, $words, $at, $word);
        }

        if ($read === null || ! self::standsAlone($text, $words, $at, $from, $read[1])) {
            return null;
        }

        [$value, $next, $isPlainScale] = $read;
        $hasUnit = isset($words[$next]) && self::follow($text, $words, $next) && self::isUnit($words, $next);

        // Beside no currency only a multiple of a thousand or more is an amount, and what may be a year is not.
        return $hasUnit || ($value >= 1000 && ! $isPlainScale && ($value < 1900 || $value > 2100)) ? [$value, $next, $from] : null;
    }

    /** @return array{0: float, 1: int, 2: bool}|null the third: it is one of a thousand or a million and names no number of them */
    private static function english(string $text, array $words, int $at): ?array
    {
        $total = 0.0;
        $group = null;
        $least = INF;
        $isPlain = true;
        $next = $at;

        while (isset($words[$next]) && ($next === $at || self::follow($text, $words, $next))) {
            $word = $words[$next][0];
            $isJoined = false;

            if ($word === 'and' && $next > $at && isset($words[$next + 1]) && self::follow($text, $words, $next + 1)) {
                // "and" stands behind a hundred or a thousand and before what is less than a hundred.
                if (($group === null && $total === 0.0) || ($group !== null && fmod($group, 100) !== 0.0)) {
                    break;
                }

                $isJoined = true;
                $word = $words[$next + 1][0];
            }

            $behind = isset($words[$next + 1]) && self::follow($text, $words, $next + 1) ? $words[$next + 1][0] : '';
            $skip = $isJoined ? 2 : 1;

            if (in_array($word, ['a', 'an'], true) && $next === $at && ($behind === 'hundred' || isset(self::EN_SCALES[$behind]))) {
                $group = 1;
            } elseif (isset(self::EN[$word]) && self::fits($group, $value = self::EN[$word])) {
                $group += $value;
                $isPlain = $isPlain && $value === 1 && $group === 1;
            } elseif ($word === 'hundred' && ! $isJoined && $group !== null && $group < 20) {
                $group *= 100;
                $isPlain = false;
            } elseif (isset(self::EN_SCALES[$word]) && ! $isJoined && $group !== null && self::EN_SCALES[$word] < $least) {
                $least = self::EN_SCALES[$word];
                $total += $group * $least;
                $group = null;
            } else {
                break;
            }

            $next += $skip;
        }

        return $next === $at || ($total === 0.0 && $group === null) ? null : [$total + (float) $group, $next, $isPlain];
    }

    /** Whether a number below a hundred may stand behind what was read of its group. */
    private static function fits(int|float|null $group, int $value): bool
    {
        $rest = $group === null ? 0 : (int) fmod($group, 100);

        return $rest === 0 || ($rest >= 20 && $rest % 10 === 0 && $value < 10);
    }

    /** @return array{0: float, 1: int, 2: bool}|null */
    private static function arabic(string $text, array $words, int $at, string $first): ?array
    {
        $total = 0.0;
        [$hundreds, $units, $tens] = [0, 0, 0];
        $least = INF;
        $isPlain = true;
        $next = $at;

        while (isset($words[$next]) && ($next === $at || self::follow($text, $words, $next))) {
            [$front, $word] = $next === $at ? ['و', $first] : self::apart($words[$next][0]) ?? ['', $words[$next][0]];

            // "By" or "for" before a number in the middle begins another one.
            if (! in_array($front, ['', 'و', 'ال', 'وال'], true)) {
                break;
            }

            $isJoined = str_starts_with($front, 'و');

            $behind = isset($words[$next + 1]) && self::follow($text, $words, $next + 1) ? $words[$next + 1][0] : '';
            $group = $hundreds + $units + $tens;
            [$scale, $times] = self::scaleOf($word);

            if ($scale !== null) {
                // Thousands of something, and nobody says how many.
                if ($scale >= $least || ($group === 0 && self::isOfMany($word)) || ($group > 0 && ($isJoined || $times === 2)) || ($group === 0 && ! $isJoined)) {
                    break;
                }

                // "ألفا دينار" are two thousand, and "أربعون ألفا" forty.
                if ($times === null && $group === 0 && preg_match(self::UNITS, $behind) !== 1) {
                    break;
                }

                $isPlain = $isPlain && $group === 0 && $times === 1;
                $total += ($group > 0 ? $group : ($times ?? 2)) * $scale;
                $least = $scale;
                [$hundreds, $units, $tens] = [0, 0, 0];
                $next++;

                continue;
            }

            if (($value = self::which(self::AR_UNITS, $word)) !== null && $isJoined && $units === 0 && $tens === 0) {
                if ($value >= 3 && $value <= 9 && $hundreds === 0 && preg_match('/^'.self::AR_HUNDRED.'$/u', $behind) === 1) {
                    $hundreds = $value * 100;
                    $next++;
                } elseif ($value <= 9 && preg_match('/^عشره?$/u', $behind) === 1) {
                    // A teen is whole: no ten stands behind it.
                    [$units, $tens] = [$value, 10];
                    $next++;
                } else {
                    $units = $value;
                }
            } elseif (($value = self::which(self::AR_TENS, $word)) !== null && $isJoined && $tens === 0 && $units < 10) {
                $tens = $value * 10;
            } elseif ($isJoined && $group === 0 && ($value = self::hundredsOf($word)) !== null) {
                $hundreds = $value;
            } else {
                break;
            }

            $isPlain = false;
            $next++;
        }

        $all = $total + $hundreds + $units + $tens;

        return $all === 0.0 ? null : [$all, $next, $isPlain];
    }

    private static function hundredsOf(string $word): ?int
    {
        return match (true) {
            preg_match('/^'.self::AR_HUNDRED.'$/u', $word) === 1 => 100,
            preg_match('/^(?:مئت|مائت|ميت)(?:ان|ين|ا|ي)$/u', $word) === 1 => 200,
            default => ($times = self::which(self::AR_HUNDREDS, $word)) === null ? null : $times * 100,
        };
    }

    /** @return array{0: int|null, 1: int|null} what it multiplies by, and one or two of it; null where the word alone does not say */
    private static function scaleOf(string $word): array
    {
        foreach (self::AR_SCALES as $names => $scale) {
            if (preg_match('/^(?:'.$names.')$/u', $word) === 1) {
                return [$scale, 1];
            }

            if (preg_match('/^(?:'.explode('|', $names)[0].')(?:(ا)|ان|ين|ي)$/u', $word, $found) === 1) {
                return [$scale, isset($found[1]) ? null : 2];
            }
        }

        return [null, null];
    }

    private static function which(string $of, string $word): ?int
    {
        return preg_match($of, $word, $found) === 1 ? count($found) - 1 : null;
    }

    private static function isArabicNumber(string $word): bool
    {
        return self::which(self::AR_UNITS, $word) !== null || self::which(self::AR_TENS, $word) !== null || self::hundredsOf($word) !== null || self::scaleOf($word)[0] !== null;
    }

    /** Whether it is the word for several thousands or millions, as in "آلاف الدنانير". */
    private static function isOfMany(string $word): bool
    {
        return array_any(array_keys(self::AR_SCALES), static fn (string $names): bool => in_array($word, array_slice(explode('|', $names), 1), true) && preg_match('/^(?:بليون|ترليون)$/u', $word) !== 1);
    }

    /**
     * A folded word that is a number, and what is written onto its front: "and", "with", "for", "like" and the article.
     * The first and the second day of the week are written as "the one" and "the two" are, and are no numbers; "in the hundred" is a share.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function apart(string $word): ?array
    {
        if (self::isArabicNumber($word)) {
            return ['', $word];
        }

        return preg_match('/^('.self::ONTO_IT.')(.+)$/u', $word, $found) === 1 && self::isArabicNumber($found[2]) && preg_match('/ل(?:احد|اثنين)$|^بال'.self::AR_HUNDRED.'$/u', $word) !== 1 ? [$found[1], $found[2]] : null;
    }

    /**
     * The number a word begins with, behind what is written onto its front.
     *
     * @param  array{0: string, 1: int, 2: int, 3: string}  $word
     * @return array{0: string|null, 1: int} the word, and how many bytes stand before it
     */
    private static function withoutPrefix(array $word): array
    {
        $apart = self::apart($word[0]);

        if ($apart === null) {
            return [null, 0];
        }

        // Counted in the word as it was written, with its marks.
        preg_match('/^(?:[\p{L}][\p{M}\x{0640}]*){'.mb_strlen($apart[0]).'}/u', $word[3], $front);

        return [$apart[1], strlen($front[0] ?? '')];
    }

    /** Nothing but a space or a hyphen stands between a word and the one before it. */
    private static function follow(string $text, array $words, int $at): bool
    {
        $between = substr($text, $words[$at - 1][2], $words[$at][1] - $words[$at - 1][2]);

        return $between !== '' && preg_match('/^(?:[ \x{00A0}\x{202F}]|\x{2066}|\x{2069}|-|\x{2011})+$/u', $between) === 1;
    }

    /** It is no part of a larger number, of a range or of a share, which these words would tell wrongly. */
    private static function standsAlone(string $text, array $words, int $at, int $from, int $next): bool
    {
        if (preg_match('/\d[\s\x{00A0}\x{202F}\p{Pd}*]*\p{L}{0,4}$/u', substr($text, 0, $from)) === 1) {
            return false;
        }

        $isNumber = static fn (string $word): bool => isset(self::EN[$word]) || isset(self::EN_SCALES[$word]) || $word === 'hundred' || self::apart($word) !== null;
        // "Two thousand, three hundred" may be one amount or two of them, and so may what a dash, a new line or a star
        // stands in. Only the end of a sentence parts two numbers for certain.
        $isListed = static fn (int $one): bool => isset($words[$one]) && $one > 0 && $isNumber($words[$one][0]) && $isNumber($words[$one - 1][0]) && ! self::follow($text, $words, $one)
            && preg_match('/[.!?؟]\s/u', substr($text, $words[$one - 1][2], $words[$one][1] - $words[$one - 1][2])) !== 1;

        if (($at > 0 && $isListed($at)) || $isListed($next)) {
            return false;
        }

        $before = $at > 0 && self::follow($text, $words, $at) ? $words[$at - 1][0] : '';
        $further = $at > 1 && in_array($before, self::JOINS, true) && self::follow($text, $words, $at - 1) ? $words[$at - 2][0] : '';

        if ($isNumber($before) || $isNumber($further) || preg_match(self::PARTS, $before) === 1 || (in_array($before, ['a', 'of'], true) && $at > 1 && preg_match(self::PARTS, $words[$at - 2][0]) === 1)) {
            return false;
        }

        for ($ahead = $next; $ahead < $next + 3 && isset($words[$ahead]) && self::follow($text, $words, $ahead); $ahead++) {
            $word = $words[$ahead][0];

            if (preg_match(self::PARTS, $word) === 1) {
                return false;
            }

            if (! in_array($word, [...self::JOINS, 'a'], true)) {
                return ! $isNumber($word);
            }
        }

        return true;
    }

    /** @param  list<array{0: string, 1: int, 2: int, 3: string}>  $words */
    private static function isUnit(array $words, int $at): bool
    {
        $word = $words[$at][0];
        $behind = $words[$at + 1][0] ?? '';

        return match ($word) {
            'per' => $behind === 'cent',
            'في' => in_array($behind, ['المئه', 'المائه'], true),
            default => preg_match(self::UNITS, $word) === 1 || preg_match(self::CODES, $words[$at][3]) === 1 || (preg_match('/^(?:kuwaiti|saudi|emirati|qatari|bahraini|omani|us|american)$/', $word) === 1 && preg_match(self::UNITS, $behind) === 1),
        };
    }
}
