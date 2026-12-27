<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** Google Analytics says "(not set)" where a country is not known, which is no country. */
final class GoogleAnalytics implements ShapesARow
{
    /** Where the country stands among the things the manifest asks for. */
    private const COUNTRY = 5;

    public function shape(string $dataset, array $told): array
    {
        $country = $told['dimensionValues'][self::COUNTRY]['value'] ?? null;

        return [$told + ['@country' => is_string($country) && preg_match('/^[A-Z]{2}$/D', $country) === 1 && $country !== 'ZZ' ? $country : null]];
    }
}
