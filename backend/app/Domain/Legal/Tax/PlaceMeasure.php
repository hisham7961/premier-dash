<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/** What somebody can record about one place for a period, so that a profit can be divided or relieved. */
final class PlaceMeasure
{
    /** What was earned there. It has no whole beside it: that is the profit in the books. */
    public const PROFIT = 'profit';

    public const SALES = 'sales';

    public const WAGES = 'wages';

    public const PROPERTY = 'property';

    /** A number and not an amount. */
    public const PEOPLE = 'people';

    /** @var list<string> */
    public const ALL = [self::PROFIT, self::SALES, self::WAGES, self::PROPERTY, self::PEOPLE];

    /** @var list<string> those that say how much of a whole is there */
    public const OF_A_WHOLE = [self::SALES, self::WAGES, self::PROPERTY, self::PEOPLE];

    /** @return array{0: string, 1: string} as it stands inside a sentence, in English and in Arabic */
    public static function named(string $measure): array
    {
        return [(string) __('legal_tax_places.measure.'.$measure, locale: 'en'), (string) __('legal_tax_places.measure.'.$measure, locale: 'ar')];
    }

    /**
     * Each as a form and a list name it, with what has to be given for it.
     *
     * @return list<array{code: string, en: string, ar: string, has_a_whole: bool, is_a_number: bool}>
     */
    public static function offered(): array
    {
        return array_map(static fn (string $measure): array => [
            'code' => $measure,
            'en' => (string) __('legal_tax_places.label.'.$measure, locale: 'en'),
            'ar' => (string) __('legal_tax_places.label.'.$measure, locale: 'ar'),
            'has_a_whole' => in_array($measure, self::OF_A_WHOLE, true),
            'is_a_number' => $measure === self::PEOPLE,
        ], self::ALL);
    }

    /**
     * Several of them, one after another.
     *
     * @param  list<string>  $measures
     * @return array{0: string, 1: string}
     */
    public static function several(array $measures): array
    {
        $named = array_map(self::named(...), $measures);

        return [implode(', ', array_column($named, 0)), implode('، ', array_column($named, 1))];
    }
}
