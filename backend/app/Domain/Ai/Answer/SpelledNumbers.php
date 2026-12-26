<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

/**
 * Amounts a text gives in words: a number beside a currency, a unit or a share, one of a hundred, a thousand or
 * more, and so many times or parts of something. What has one meaning is read before by {@see AmountsInWords};
 * what is left is found here and not worked out, since a sentence can say it in more ways than a rule can read. A number that only counts, as in "three branches", is not among them.
 */
final class SpelledNumbers
{
    private const EN = 'one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|(?:thir|four|fif|six|seven|eigh|nine)teen|twenty|thirty|fou?rty|fifty|sixty|seventy|eighty|ninety|dozen';

    private const EN_LARGE = 'hundred|thousand|million|billion|trillion';

    private const EN_UNITS = 'dinars?|fils|dollars?|euros?|pounds?|riyals?|rials?|dirhams?|cents?|kwd|bhd|omr|sar|aed|qar|usd|eur|gbp|per ?cent|percentage|units?|pieces?|%';

    /** Folded as `LegalClaims::fold()` does: without marks, and each letter in one form. */
    private const AR = 'واحده?|اثن(?:ان|ين|ا|ي)|اثنت(?:ان|ين|ا|ي)|ثلاثه?|اربعه?|خمسه?|سته?|سبعه?|ثمان(?:يه|ي)?|تسعه?|عشره?|عشر(?:ون|ين)|ثلاث(?:ون|ين)|اربع(?:ون|ين)|خمس(?:ون|ين)|ست(?:ون|ين)|سبع(?:ون|ين)|ثمان(?:ون|ين)|تسع(?:ون|ين)|بضعه?|عشرات';

    private const AR_LARGE = '(?:ثلاث|اربع|خمس|ست|سبع|ثمان|ثماني|تسع)?(?:مئه|مائه|ميه)|مئات|(?:مئت|مائت)(?:ان|ين|ا|ي)|الف|الاف|الف(?:ان|ين|ا|ي)|مليون|ملايين|مليون(?:ان|ين|ا|ي)|مليار|مليارات|مليار(?:ان|ين|ا|ي)|تريليون';

    private const AR_UNITS = '(?:ال)?(?:دينار|دنانير|فلس|فلوس|دولار|دولارات|يورو|جنيه|جنيهات|ريال|ريالات|درهم|دراهم|وحده|وحدات|قطعه|قطع)|بالمئه|بالمائه|في المئه|في المائه|%|٪';

    /** Behind digits it is read with them: "450 thousand". */
    private const NOT_BEHIND_DIGITS = '(?<!\d)(?<!\d[ \x{00A0}\x{202F}-])';

    /** A thousand and more in one, two or many, and hundreds of something, in whichever case. */
    private const AR_SCALES = '(?:الف|مليون|مليار|بليون|تريليون|ترليون)(?:ان|ين|ا|ي)?|الاف|ملايين|مليارات|بلايين|تريليونات|مئات';

    /** Large ones that nobody worked out, with the words that say how many of them: "several hundred thousand", "نصف مليون". */
    private const LARGE = '(?:(?<![\p{L}])(?:(?:half|quarters?|thirds?|several|few|many|some|dozens?|tens|hundreds?|thousands?)[ -](?:of )?)*(?:an? |one )?'.self::NOT_BEHIND_DIGITS.'(?:thousands?|millions?|billions?|trillions?)(?![\p{L}])'
        .'|(?<![\p{L}])(?:(?:'.self::AR.'|'.self::AR_LARGE.'|نصف|ربع|ثلث|عده)[^\p{L}.\d]{1,4})?'.self::NOT_BEHIND_DIGITS.'(?<![\p{L}])[وف]?(?:[بك]?ال|لل|[بلك])?(?:'.self::AR_SCALES.')(?![\p{L}]))';

    /** So many of a currency, and nobody says how many. */
    private const MANY = '(?<![\p{L}])(?:(?:several|few|many|some) hundred|(?:tens|dozens|hundreds) of) (?:[a-z]+i )?(?:'.self::EN_UNITS.')(?![\p{L}])';

    /** @var list<string> */
    private const SHAPES = [
        // Five hundred, a thousand, two million: an amount whatever stands beside it.
        '(?<![\p{L}])(?:an?|'.self::EN.')[ -](?:'.self::EN_LARGE.')(?![\p{L}])',
        '(?<![\p{L}])(?:'.self::EN.')(?:[ -](?:'.self::EN.'))? (?:[a-z]+i )?(?:'.self::EN_UNITS.')(?![\p{L}])',
        // Doubled, half of it, three times as much.
        '(?<![\p{L}])(?:doubl(?:ed?|es|ing)(?!-| entry| check)|tripl(?:ed?|es|ing)|trebled?|quadrupl(?:ed?|es|ing)|halv(?:ed?|es|ing)|twice|[a-z]+fold)(?![\p{L}])',
        '(?<![\p{L}])(?<!first )(?<!second )(?<!other )half(?![\p{L}])(?!-year| year)',
        '(?<![\p{L}])(?:'.self::EN.'|\d+) times(?! (?:a|per|each) )(?![\p{L}])',
        '(?<![\p{L}])(?:a|one|two|three|four)[ -](?:third|quarter|fifth|tenth)s?(?: of)(?![\p{L}])',
        '(?<![\p{L}])'.self::NOT_BEHIND_DIGITS.'و?(?:'.self::AR.'|'.self::AR_LARGE.')(?: و?(?:'.self::AR.'|'.self::AR_LARGE.'))*(?: من)? (?:'.self::AR_UNITS.')(?![\p{L}])',
        '(?<![\p{L}])[وب]?(?:'.self::AR.') (?:'.self::AR_LARGE.')(?![\p{L}])',
        '(?<![\p{L}])[وبيت]{0,2}(?:ت?ضاعف(?:ت|ا)?|مضاعفه?|ضعف(?:ا|ي|ين|ان)?|اضعاف)(?![\p{L}])',
        '(?<![\p{L}])[وبل]?(?:نصف|ثلث|ثلث[اي]|ثلث(?:ان|ين)|ربع)(?! ?(?:ال)?سن)(?![\p{L}])',
        self::MANY,
        self::LARGE,
    ];

    /**
     * Amounts of a thousand and more that stand in words and nobody read, as they stand. One that only says "a thousand" is
     * told as what it is worth.
     *
     * @return list<string>
     */
    public static function large(string $text): array
    {
        preg_match_all('/'.self::MANY.'|'.self::LARGE.'/u', LegalClaims::fold(AmountsInWords::inDigits($text)), $found);
        $plain = ['a thousand' => '1000', 'الف' => '1000', 'a million' => '1000000', 'مليون' => '1000000', 'a billion' => '1000000000', 'مليار' => '1000000000'];

        return array_values(array_unique(array_map(static fn (string $one): string => $plain[preg_replace('/^one (?=\p{L}+$)/u', 'a ', $one)] ?? $one, $found[0])));
    }

    /** How many of them a text holds. */
    public static function in(string $text): int
    {
        return (int) preg_match_all('/'.implode('|', self::SHAPES).'/u', LegalClaims::fold($text));
    }
}
