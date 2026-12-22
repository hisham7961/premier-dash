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

    public static function isKnown(mixed $place): bool
    {
        return is_string($place)
            && (isset(self::REGIONS[$place]) || preg_match('/^[A-Z]{2}$/', $place) === 1);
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
