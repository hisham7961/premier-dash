<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Whether every number in what a model wrote stands in what it was given. One that does not is made up, or worked out by it. */
final class NumbersInWords
{
    private const A_NUMBER = '/(?<![\p{L}\p{N}])[-−]?\d[\d,.]*\d|(?<![\p{L}\p{N}])[-−]?\d/u';

    /**
     * @param  mixed  $given  everything that was laid before it
     * @return list<string> numbers nobody gave it
     */
    public static function strange(string $text, mixed $given): array
    {
        $known = [];

        foreach (self::in(json_encode($given, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) as $one) {
            $known[self::plain($one)] = true;
        }

        return array_values(array_unique(array_filter(self::in($text), static fn (string $one): bool => ! self::isKnown($one, $known))));
    }

    /** @param  array<array-key, true>  $known */
    private static function isKnown(string $one, array $known): bool
    {
        $plain = self::plain($one);

        if (isset($known[$plain])) {
            return true;
        }

        // Told shorter than it was given: rounded to as many places as were written.
        $places = strlen(explode('.', self::digits($one))[1] ?? '');

        foreach (array_keys($known) as $given) {
            $given = (string) $given;

            if (str_contains($given, '.') && self::plain(self::rounded($given, $places)) === $plain) {
                return true;
            }
        }

        return false;
    }

    private static function rounded(string $number, int $places): string
    {
        return (string) BigDecimal::of($number)->toScale($places, RoundingMode::HALF_UP);
    }

    /** @return list<string> */
    private static function in(string $text): array
    {
        $text = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',']);
        // The parts of a day are numbers of their own.
        $text = (string) preg_replace('/(\d{4})-(\d{2})-(\d{2})/', '$1 $2 $3', $text);
        preg_match_all(self::A_NUMBER, $text, $found);

        return $found[0];
    }

    private static function digits(string $number): string
    {
        return str_replace([',', '−', '-'], '', rtrim($number, '.,'));
    }

    /** Without signs, separators and noughts that say nothing. */
    private static function plain(string $number): string
    {
        $digits = self::digits($number);
        $digits = substr_count($digits, '.') > 1 ? str_replace('.', '', $digits) : $digits;
        $digits = str_contains($digits, '.') ? rtrim(rtrim($digits, '0'), '.') : $digits;

        return ltrim($digits, '0') === '' ? '0' : (str_starts_with($t = ltrim($digits, '0'), '.') ? '0'.$t : $t);
    }
}
