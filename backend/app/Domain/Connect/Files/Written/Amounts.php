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

    /** What may stand beside a figure without meaning anything more than the column does. */
    private const SIGNS = '/^(?:[$€£¥₹]|د\.ك\.?|د\.إ\.?|ر\.س\.?|ج\.م\.?)\s*|\s*(?:[$€£¥₹]|د\.ك\.?|د\.إ\.?|ر\.س\.?|ج\.م\.?)$/u';

    /** @return array{0: ?string, 1: ?string} the amount as plain digits, null where it is none, and the currency written beside it */
    public static function read(string $said, string $style): array
    {
        $said = Digits::of($said);
        $currency = null;

        if (preg_match('/^([A-Z]{3})\s*(?=[\d(.+-])|(?<=[\d).,])\s*([A-Z]{3})$/', $said, $beside) === 1) {
            $currency = ($beside[1] ?? '') ?: $beside[2];
            $said = trim(str_replace($currency, '', $said));
        }

        $said = (string) preg_replace(self::SIGNS, '', $said);
        // `٫` stands before decimals and `٬` between thousands, whatever the other two mean here.
        $said = strtr($said, $style === self::POINT ? ['٫' => '.', '٬' => ','] : ['٫' => ',', '٬' => '.']);
        $isLess = false;

        if (preg_match('/^\((.+)\)$/', $said, $inside) === 1 || preg_match('/^-\s*(.+)$/', $said, $inside) === 1 || preg_match('/^(.+?)\s*(?:-|DR|Dr)$/', $said, $inside) === 1) {
            [$said, $isLess] = [(string) preg_replace(self::SIGNS, '', trim($inside[1])), true];
        } elseif (preg_match('/^\+\s*(.+)$/', $said, $inside) === 1 || preg_match('/^(.+?)\s*(?:CR|Cr)$/', $said, $inside) === 1) {
            $said = trim($inside[1]);
        }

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
        $ways = new WaysOf(self::ALL, static fn (string $one, string $style): ?string => self::read($one, $style)[0]);

        foreach ($said as $one) {
            $ways->hear($one);
        }

        return $ways->told();
    }
}
