<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Written;

/**
 * How a table writes its amounts, and what one of them is.
 *
 * `1,250` is a thousand and more to one bank and one and a quarter to another, and in dinars both happen. Which of the
 * two a column means is settled by what else stands in it. Where nothing does, whoever has the file is asked.
 */
final class Amounts
{
    /** `1,234.50` */
    public const POINT = 'point';

    /** `1.234,50` */
    public const COMMA = 'comma';

    public const ALL = [self::POINT, self::COMMA];

    /** What stands beside a figure in place of the three letters of a currency. */
    private const SIGN = '[$€£¥₹]|د\.ك|د\.إ|ر\.س|ج\.م';

    private const SIGNS = '/^(?:('.self::SIGN.')\.?)\s*|\s*(?:('.self::SIGN.')\.?)$/u';

    /** Each of them that means one currency. */
    private const MEANS = ['€' => 'EUR', '£' => 'GBP', '₹' => 'INR', 'د.ك' => 'KWD', 'د.إ' => 'AED', 'ر.س' => 'SAR', 'ج.م' => 'EGP'];

    /** Each that several use, and which. It says nothing by itself, and only goes with one of them. */
    private const USED_BY = [
        '$' => ['USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD', 'TWD', 'MXN', 'ARS', 'CLP', 'COP', 'BRL', 'JMD', 'TTD', 'BSD', 'BBD', 'BMD', 'BZD', 'FJD', 'GYD', 'KYD', 'LRD', 'NAD', 'SRD', 'XCD', 'UYU', 'DOP'], '¥' => ['JPY', 'CNY'],
    ];

    /** Whether what stood beside an amount goes with a currency: its three letters, or a sign that it uses. */
    public static function goesWith(string $beside, string $currency): bool
    {
        return $beside === $currency || in_array($currency, self::USED_BY[$beside] ?? [], true);
    }

    /** Whether it is a sign that several currencies use, and so names none. */
    public static function isOpen(string $beside): bool
    {
        return isset(self::USED_BY[$beside]);
    }

    /** @return array{0: ?string, 1: ?string} the amount as plain digits, null where it is none, and the currency written beside it, or a sign that is {@see self::isOpen()} */
    public static function read(string $said, string $style): array
    {
        $said = Digits::of($said);

        // Most cells hold a plain figure, and all that follows would leave it as it is.
        if (preg_match($style === self::POINT ? '/^(-?)(\d{1,18})(?:\.(\d{1,10}))?$/D' : '/^(-?)(\d{1,18})(?:,(\d{1,10}))?$/D', $said, $plain) === 1) {
            return [$plain[1].(ltrim($plain[2], '0') ?: '0').(isset($plain[3]) ? '.'.$plain[3] : ''), null];
        }

        $currency = null;

        if (preg_match('/^([A-Z]{3})\s*(?=[\d(.+-])|(?<=[\d).,])\s*([A-Z]{3})$/', $said, $beside) === 1) {
            $currency = ($beside[1] ?? '') ?: $beside[2];
            $said = trim(str_replace($currency, '', $said));
        }

        $sign = null;
        $without = static function (string $said) use (&$sign): string {
            return trim((string) preg_replace_callback(self::SIGNS, static function (array $found) use (&$sign): string {
                $sign ??= ($found[1] ?? '') ?: $found[2];

                return '';
            }, $said));
        };
        $said = $without($said);
        // `٫` stands before decimals and `٬` between thousands, whatever the other two mean here.
        $said = strtr($said, $style === self::POINT ? ['٫' => '.', '٬' => ','] : ['٫' => ',', '٬' => '.']);
        $isLess = false;

        if (preg_match('/^\((.+)\)$/', $said, $inside) === 1 || preg_match('/^-\s*(.+)$/', $said, $inside) === 1 || preg_match('/^(.+?)\s*(?:-|DR|Dr)$/', $said, $inside) === 1) {
            [$said, $isLess] = [$without(trim($inside[1])), true];
        } elseif (preg_match('/^\+\s*(.+)$/', $said, $inside) === 1 || preg_match('/^(.+?)\s*(?:CR|Cr)$/', $said, $inside) === 1) {
            $said = $without(trim($inside[1]));
        }

        $currency ??= $sign === null ? null : self::MEANS[$sign] ?? $sign;

        [$whole, $decimals] = $style === self::POINT
            ? ['/^(\d{1,3}(?:[, \']\d{3})+|\d{1,18})(?:\.(\d{0,10}))?$/D', '/^\.(\d{1,10})$/D']
            : ['/^(\d{1,3}(?:[. \']\d{3})+|\d{1,18})(?:,(\d{0,10}))?$/D', '/^,(\d{1,10})$/D'];

        if (preg_match($whole, $said, $read) !== 1) {
            if (preg_match($decimals, $said, $read) !== 1) {
                return [null, $currency];
            }

            $read = ['', '0', $read[1]];
        }

        $plain = ltrim(str_replace([',', '.', ' ', "'"], '', $read[1]), '0') ?: '0';
        $after = $read[2] ?? '';

        return [($isLess ? '-' : '').$plain.($after === '' ? '' : '.'.$after), $currency];
    }

    /**
     * The ways a column can be read, and whether it makes a difference which.
     *
     * @param  iterable<string>  $said
     * @return array{fits: list<string>, asks: bool} `asks` where more than one fits and they say different amounts
     */
    public static function waysOf(iterable $said): array
    {
        $ways = self::ways();

        foreach ($said as $one) {
            $ways->hear($one);
        }

        return $ways->told();
    }

    public static function ways(): WaysOf
    {
        return new WaysOf(self::ALL, static fn (string $one, string $style): ?string => self::read($one, $style)[0]);
    }
}
