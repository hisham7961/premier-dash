<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

/**
 * Where data sits: a country, or one of the few regions a contract names instead of a country.
 *
 * Geography and not law. Whether data must stay in a place is a requirement somebody records; this
 * only says whether one place is inside another, and says "cannot tell" where a region was recorded
 * and a country was asked for.
 */
final class Places
{
    /** @var array<string, list<string>> */
    public const REGIONS = [
        'EU' => [
            'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE',
            'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
        ],
        'EEA' => [
            'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE',
            'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'IS', 'LI', 'NO',
        ],
        'GCC' => ['AE', 'BH', 'KW', 'OM', 'QA', 'SA'],
    ];

    /** Regions whose every member is inside another region. */
    private const INSIDE = ['EU' => ['EEA']];

    /** @var array<string, array{0: string, 1: string}> */
    private const REGION_NAMES = [
        'EU' => ['European Union', 'الاتحاد الأوروبي'],
        'EEA' => ['European Economic Area', 'المنطقة الاقتصادية الأوروبية'],
        'GCC' => ['Gulf Cooperation Council', 'دول مجلس التعاون الخليجي'],
    ];

    /** Two-letter codes the language data names that are a group, a part or a placeholder. */
    private const NOT_A_COUNTRY = ['AC', 'CP', 'CQ', 'DG', 'EA', 'EU', 'EZ', 'IC', 'QO', 'TA', 'UN', 'XA', 'XB', 'ZZ'];

    /** @var array<string, array{0: string, 1: string}>|null */
    private static ?array $countries = null;

    public static function isKnown(mixed $place): bool
    {
        return is_string($place) && (isset(self::REGIONS[$place]) || isset(self::countries()[$place]));
    }

    /**
     * What a place is called. A person reads a country, never its code.
     *
     * @return array{code: string, name: string, name_ar: string}
     */
    public static function named(string $place): array
    {
        [$name, $nameAr] = self::REGION_NAMES[$place] ?? self::countries()[$place] ?? [$place, $place];

        return ['code' => $place, 'name' => $name, 'name_ar' => $nameAr];
    }

    /**
     * Every place a register accepts: the regions, then the countries by name.
     *
     * @return list<array{value: string, label: string, label_ar: string}>
     */
    public static function options(): array
    {
        $countries = self::countries();
        uasort($countries, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));

        return array_map(static function (string $place): array {
            $named = self::named($place);

            return ['value' => $place, 'label' => $named['name'], 'label_ar' => $named['name_ar']];
        }, [...array_keys(self::REGION_NAMES), ...array_keys($countries)]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    private static function countries(): array
    {
        if (self::$countries !== null) {
            return self::$countries;
        }

        $countries = [];

        foreach (\ResourceBundle::create('en', 'ICUDATA-region', true)?->get('Countries') ?? [] as $code => $name) {
            if (preg_match('/^[A-Z]{2}$/', (string) $code) === 1 && ! in_array($code, self::NOT_A_COUNTRY, true)) {
                $countries[$code] = [(string) $name, (string) \Locale::getDisplayRegion('-'.$code, 'ar')];
            }
        }

        return self::$countries = $countries;
    }

    /**
     * Whether `$actual` is inside any of `$allowed`.
     *
     * @param  list<string>  $allowed
     * @return bool|null Null where a region was recorded and the answer depends on which country of it.
     */
    public static function within(string $actual, array $allowed): ?bool
    {
        $couldBe = false;

        foreach ($allowed as $place) {
            if ($actual === $place
                || in_array($place, self::INSIDE[$actual] ?? [], true)
                || in_array($actual, self::REGIONS[$place] ?? [], true)) {
                return true;
            }

            $couldBe = $couldBe || self::overlap($actual, $place);
        }

        return $couldBe ? null : false;
    }

    private static function overlap(string $region, string $place): bool
    {
        if (! isset(self::REGIONS[$region])) {
            return false;
        }

        return array_intersect(self::REGIONS[$region], self::REGIONS[$place] ?? [$place]) !== [];
    }
}
