<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Support\Reading\AmountsInText;
use App\Domain\Support\Reading\Folded;

/**
 * Whether words hold an amount, a share, a quantity, a number to call or a way to write to somebody.
 *
 * It reads what people write in a hurry: `45k`, `KD 5`, `99 88 77 66`, "two million dinars". A number that is part of a
 * word, such as in S24 or 50ml, is a name or a size.
 */
final class FigureInWords
{
    private const MONEY = 'usd|eur|gbp|kwd|kd|sar|sr|aed|dhs?|qar|qr|bhd|bd|omr|ro|egp|le|jod|jd|dollars?|euros?|pounds?|dinars?|fils|riyals?|rials?|dirhams?'
        .'|دولار|دينار|دنانير|دينارا|فلس|ريال|ريالات|درهم|دراهم|جنيه|يورو|د ك|ر س|د ا|ج م|ر ق|د ب|ر ع';

    private const SHARE = 'per ?cent|pct|percentage|(?:بال|في ال)(?:ميه|مايه)';

    private const TIMES = 'hundred|thousand|million|billion|mn|mln|bn|مليون|ملايين|مليوني|مليونين|مليونان|مليار|مليارين|الف|الفين|الاف|ميه|مايه|ميتين|ميات';

    private const NUMBER = 'one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fifty|sixty|seventy|eighty|ninety|half|quarter|dozen'
        .'|واحد|اثن(?:ين|ان)|ثلاث(?:ه|ين|ون)?|اربع(?:ه|ين|ون)?|خمس(?:ه|ين|ون)?|ست(?:ه|ين|ون)?|سبع(?:ه|ين|ون)?|ثماني(?:ه)?|ثمان(?:ين|ون)|تسع(?:ه|ين|ون)?|عشر(?:ه|ين|ون)?|نصف|ربع';

    /** @param  list<string>  $open  names that may be said, as {@see ReadWords} reads them. A number in one is part of it */
    public static function holds(string $written, array $open = []): bool
    {
        $text = self::readWithout($written, $open);

        // Two figures or more that stand alone are a number of something, and nobody can tell from them of what.
        return self::saysAnAmount($text) || preg_match('/(?<![\p{L}\d])\d[\d.,]*\d(?![\p{L}\d])/u', $text) === 1;
    }

    /** The same where a number alone is how a site counts its pages and its goods. */
    public static function holdsAnAmount(string $written): bool
    {
        return self::saysAnAmount(self::readWithout($written, []));
    }

    /** An address of mail, a link or a number to call, also where the signs are written as words. */
    public static function saysWhereToWrite(string $written): bool
    {
        return preg_match('/@|https?:|www\.|\+\s?\d|(?:^|\s)[\p{L}\p{N}._-]+\s*[(\[]?\s*\bat\b\s*[)\]]?\s*[\p{L}\p{N}-]+(?:\s*[(\[]?\s*\bdot\b\s*[)\]]?\s*|\.)\p{L}{2,}/iu', self::plain($written)) === 1;
    }

    private static function saysAnAmount(string $text): bool
    {
        [$money, $share, $times, $number] = [self::MONEY, self::SHARE, self::TIMES, self::NUMBER];

        return AmountsInText::in(Folded::of(mb_strtoupper($text))) !== []
            || preg_match("/\\d[\\d.,]*\\s*(?:%|٪|[\$€£]|(?:{$money}|{$share}|{$times})\\b)|(?:[\$€£]|\\b(?:{$money}))\\s*\\d|(?<![\\p{L}\\d])\\d[\\d.,]*[kmb]\\b/iu", $text) === 1
            || preg_match("/\\b(?:و?(?:{$number})|a|{$times})\\s+(?:and\\s+|a\\s+|و\\s*)?(?:{$times}|{$money}|{$share})\\b/iu", $text) === 1;
    }

    /** @param  list<string>  $open */
    private static function readWithout(string $written, array $open): string
    {
        $text = ' '.str_replace(' ', '  ', ReadWords::of(self::plain($written))->text).' ';

        foreach ($open as $name) {
            $text = str_replace(' '.str_replace(' ', '  ', $name).' ', ' | ', $text);
        }

        // A number that is told in groups is one number.
        return (string) preg_replace('/(?<=\d) +(?=\d)/', '', trim((string) preg_replace('/ +/', ' ', $text)));
    }

    private static function plain(string $written): string
    {
        $plain = \Normalizer::normalize($written, \Normalizer::FORM_KC);

        return $plain === false ? $written : $plain;
    }
}
