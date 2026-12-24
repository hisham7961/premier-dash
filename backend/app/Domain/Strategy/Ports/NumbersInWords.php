<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Whether every number in what a model wrote stands in what it was given. One that does not is made up, or worked out by it.
 *
 * A number is one wherever it stands: beside a letter, as the Arabic "and" does, behind a currency, or written
 * out in words. Where it is told as less than nought, what was given has to be less than nought too.
 */
final class NumbersInWords
{
    /** Two years with a dash between them are no loss. */
    private const IN_DIGITS = '(?:(?<!\p{N})[-−])?\d(?:[\d,.]*\d)?|[\p{No}\p{Nl}]';

    private const SHORT = ['k' => '1000', 'm' => '1000000', 'mn' => '1000000', 'b' => '1000000000', 'bn' => '1000000000'];

    /** By what a number before them is multiplied. "One" is left out: it is seldom a number. */
    private const SCALES = [
        'hundred' => '100', 'hundreds' => '100', 'thousand' => '1000', 'thousands' => '1000', 'million' => '1000000', 'millions' => '1000000', 'billion' => '1000000000', 'billions' => '1000000000',
        'trillion' => '1000000000000', 'trillions' => '1000000000000', 'dozen' => '12', 'dozens' => '12',
        'مئه' => '100', 'مائه' => '100', 'ميه' => '100', 'مئات' => '100', 'الف' => '1000', 'الاف' => '1000', 'الوف' => '1000', 'مليون' => '1000000', 'ملايين' => '1000000',
        'مليار' => '1000000000', 'مليارات' => '1000000000', 'بليون' => '1000000000', 'بلايين' => '1000000000', 'تريليون' => '1000000000000', 'تريليونات' => '1000000000000',
    ];

    private const WORDS = [
        'two' => '2', 'three' => '3', 'four' => '4', 'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'ten' => '10', 'eleven' => '11', 'twelve' => '12', 'thirteen' => '13', 'fourteen' => '14',
        'fifteen' => '15', 'sixteen' => '16', 'seventeen' => '17', 'eighteen' => '18', 'nineteen' => '19', 'twenty' => '20', 'thirty' => '30', 'forty' => '40', 'fifty' => '50', 'sixty' => '60', 'seventy' => '70',
        'eighty' => '80', 'ninety' => '90', 'half' => '0.5',
        'اثنان' => '2', 'اثنين' => '2', 'اثنتان' => '2', 'اثنتين' => '2', 'اثنا' => '2', 'اثني' => '2', 'ثلاثه' => '3', 'ثلاث' => '3', 'اربعه' => '4', 'اربع' => '4', 'خمسه' => '5', 'خمس' => '5', 'سته' => '6', 'ست' => '6',
        'سبعه' => '7', 'سبع' => '7', 'ثمانيه' => '8', 'ثماني' => '8', 'ثمان' => '8', 'تسعه' => '9', 'تسع' => '9', 'عشره' => '10', 'عشر' => '10', 'عشرون' => '20', 'عشرين' => '20', 'ثلاثون' => '30', 'ثلاثين' => '30',
        'اربعون' => '40', 'اربعين' => '40', 'خمسون' => '50', 'خمسين' => '50', 'ستون' => '60', 'ستين' => '60', 'سبعون' => '70', 'سبعين' => '70', 'ثمانون' => '80', 'ثمانين' => '80', 'تسعون' => '90', 'تسعين' => '90',
        'مئتان' => '200', 'مئتين' => '200', 'مائتان' => '200', 'مائتين' => '200', 'ثلاثمئه' => '300', 'ثلاثمائه' => '300', 'اربعمئه' => '400', 'اربعمائه' => '400', 'خمسمئه' => '500', 'خمسمائه' => '500',
        'ستمئه' => '600', 'ستمائه' => '600', 'سبعمئه' => '700', 'سبعمائه' => '700', 'ثمانمئه' => '800', 'ثمانمائه' => '800', 'تسعمئه' => '900', 'تسعمائه' => '900', 'الفان' => '2000', 'الفين' => '2000',
        'مليونان' => '2000000', 'مليونين' => '2000000', 'ملياران' => '2000000000', 'مليارين' => '2000000000', 'نصف' => '0.5',
    ];

    /** What Arabic writes together with the word that follows. */
    private const JOINED = '(?:[وف]?[بلك]?(?:ال|لل)?)';

    /**
     * @param  mixed  $given  everything that was laid before it
     * @return list<string> numbers nobody gave it
     */
    public static function strange(string $text, mixed $given): array
    {
        $names = $known = [];
        self::gather(json_decode(json_encode($given, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING), $names, $known);

        // A name it was given may be said again as it is.
        foreach (array_keys($names) as $name) {
            $text = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote((string) $name, '/').'(?![\p{L}\p{N}])/u', ' ', $text);
        }

        return array_values(array_unique(array_column(array_filter(self::in($text), static fn (array $one): bool => ! self::isKnown($one, $known)), 'as')));
    }

    /**
     * @param  array<array-key, true>  $names  what is called so: a key with a digit in it is no number
     * @param  array<string, array{value: string, is_less: bool}>  $known
     */
    private static function gather(mixed $given, array &$names, array &$known): void
    {
        if (is_array($given)) {
            foreach ($given as $key => $one) {
                // The place of a row in a list was not said to anybody.
                array_is_list($given) || self::gather((string) $key, $names, $known);
                self::gather($one, $names, $known);
            }

            return;
        }

        $text = is_bool($given) ? '' : (string) $given;

        if (preg_match('/^(?=\D*\d)[\p{L}_][\p{L}\p{N}_.:-]*$/u', $text) === 1) {
            $names[$text] = true;

            return;
        }

        foreach (self::in($text) as $one) {
            $value = self::plain((string) BigDecimal::of($one['value'])->multipliedBy($one['times']));
            $known[($one['is_less'] ? '-' : '').$value] = ['value' => $value, 'is_less' => $one['is_less']];
        }
    }

    /**
     * @param  array{as: string, value: string, times: string, is_less: bool}  $one
     * @param  array<string, array{value: string, is_less: bool}>  $known
     */
    private static function isKnown(array $one, array $known): bool
    {
        $said = BigDecimal::of($one['value']);
        // Told shorter than it was given: rounded to as many places as were written.
        $places = strlen(explode('.', $one['value'])[1] ?? '');

        return array_any($known, static fn (array $given): bool => (! $one['is_less'] || $given['is_less'])
            && BigDecimal::of($given['value'])->dividedBy($one['times'], $places, RoundingMode::HalfUp)->isEqualTo($said));
    }

    /** @return list<array{as: string, value: string, times: string, is_less: bool}> */
    private static function in(string $text): array
    {
        $text = strtr(mb_strtolower($text), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه',
        ]);
        $text = (string) preg_replace('/[\x{0640}\x{064B}-\x{0652}]/u', '', $text);
        // The parts of a day are numbers of their own.
        $text = (string) preg_replace('/(\d{4})-(\d{2})-(\d{2})/', '$1 $2 $3', $text);
        $all = self::SCALES + self::WORDS;
        preg_match_all(
            '/(?<digits>'.self::IN_DIGITS.')(?:(?<short>'.implode('|', array_keys(self::SHORT)).')(?![\p{L}\p{N}]))?|(?<!\p{L})'.self::JOINED.'(?<word>'.implode('|', array_keys($all)).')(?!\p{L})/u',
            $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL,
        );
        [$told, $end] = [[], null];

        foreach ($found as $one) {
            [$as, $at] = $one[0];
            $word = $one['word'][0] ?? null;
            $scale = self::SCALES[$word] ?? null;
            $last = array_key_last($told);

            // "Five hundred thousand" is one number.
            if ($scale !== null && $last !== null && trim(substr($text, $end, $at - $end)) === '') {
                $told[$last]['as'] .= ' '.$as;
                $told[$last]['times'] = (string) BigDecimal::of($told[$last]['times'])->multipliedBy($scale);
            } else {
                $digits = $one['digits'][0] ?? null;
                $value = $digits === null ? self::WORDS[$word] ?? '1' : self::digits($digits);
                $told[] = ['as' => $as, 'value' => $value, 'times' => $scale ?? self::SHORT[$one['short'][0] ?? ''] ?? '1', 'is_less' => $digits !== null && preg_match('/^[-−]/u', $digits) === 1];
            }

            $end = $at + strlen($as);
        }

        return $told;
    }

    /** Without sign and separators. A sign that is a number by itself, like that of a half, is only equal to itself. */
    private static function digits(string $number): string
    {
        $digits = str_replace([',', '−', '-'], '', $number);

        if (preg_match('/^[\d.]+$/', $digits) !== 1) {
            return mb_ord($digits).'.0000001';
        }

        return substr_count($digits, '.') > 1 ? str_replace('.', '', $digits) : $digits;
    }

    /** Without noughts that say nothing. */
    private static function plain(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
