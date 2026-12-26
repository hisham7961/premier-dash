<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Analytics\Support\Metric;
use InvalidArgumentException;

/**
 * What a figure on a page is counted in, where that is not plain to see. An amount carries its currency, and a whole
 * number without a unit is a number of things; everything else says it, so that no client has to guess.
 */
final class Unit
{
    public const PERCENT = 'percent';

    /** Between two percentages. */
    public const POINTS = 'percentage_points';

    /** So many times over, as what came back for what was spent. */
    public const TIMES = 'times';

    public const MINUTES = 'minutes';

    public const HOURS = 'hours';

    public const DAYS = 'days';

    public const ALL = [self::PERCENT, self::POINTS, self::TIMES, self::MINUTES, self::HOURS, self::DAYS];

    public static function on(Metric $figure, string $unit): Metric
    {
        if (! in_array($unit, self::ALL, true)) {
            throw new InvalidArgumentException("'{$unit}' is no unit of a page.");
        }

        return $figure->withMeta(['unit' => $unit]);
    }
}
