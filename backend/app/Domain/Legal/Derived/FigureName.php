<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\Rules\RuleWords;

/**
 * What a computed figure is called, whichever of the catalogues holds it.
 */
final class FigureName
{
    /** Where a figure means nothing until somebody says which country. */
    private const NOT_SAID_YET = ['en' => 'one country', 'ar' => 'دولة واحدة'];

    /** @return array{en: string, ar: string}|null null for a figure no catalogue holds */
    public static function of(string $key, ?string $country = null): ?array
    {
        $figure = DerivedFigure::catalogue()[$key] ?? OwnershipFigure::catalogue()[$key] ?? DealingFigure::catalogue()[$key] ?? null;

        if ($figure === null) {
            return null;
        }

        $there = $country === null || $country === '' ? self::NOT_SAID_YET : RuleWords::country($country);

        return [
            'en' => str_replace(':country', $there['en'], $figure['label']),
            'ar' => str_replace(':country', $there['ar'], $figure['label_ar']),
        ];
    }

    /**
     * The same for what a rule declares it reads.
     *
     * @param  array<string, mixed>  $input
     * @return array{en: string, ar: string}|null
     */
    public static function read(array $input): ?array
    {
        $key = $input['derived_key'] ?? null;
        $country = $input['country'] ?? null;

        return is_string($key) ? self::of($key, is_string($country) ? $country : null) : null;
    }
}
