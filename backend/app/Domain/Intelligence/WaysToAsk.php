<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\DateRange;

/**
 * Everything a figure can be grouped, dated and compared by, as `/analytics/dimensions` answers it and
 * as the pages are drawn from it where no server is at hand.
 */
final class WaysToAsk
{
    /** @return array{data: list<object>, meta: array<string, mixed>} */
    public static function described(): array
    {
        $bySource = [];

        foreach (FactSource::all() as $source) {
            $bySource[$source] = DimensionRegistry::forSource($source);
        }

        return [
            'data' => array_values(DimensionRegistry::all()),
            'meta' => [
                'by_source' => $bySource,
                'grains' => self::named(Grain::all(), Grain::labels()),
                'tax_presentations' => self::named(TaxPresentation::all(), TaxPresentation::labels()),
                'comparisons' => self::named(ComparisonMode::all(), ComparisonMode::labels()),
                'ranges' => DateRange::presets(),
            ],
        ];
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, array<string, string>>  $labels
     * @return list<array<string, string>>
     */
    private static function named(array $ids, array $labels): array
    {
        return array_map(static fn (string $id): array => ['id' => $id, ...$labels[$id]], $ids);
    }
}
