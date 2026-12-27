<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Intelligence\Economics\Contribution;
use App\Domain\Intelligence\Economics\Left;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\MetricRegistry;

/**
 * What is left of the sales of the shops after what they cost and after advertising, by the one engine that works a
 * contribution out. Each cost stands in it once, for the whole company: nothing is spread over channels here.
 */
final class Leftover
{
    /** In the order they are taken off. What a shop gave back is taken from what it sold. */
    private const COSTS = ['store_refunded', 'store_cost_of_goods', 'parcel_cost', 'payment_fees', 'ad_spend'];

    /** @return array{0: Left, 1: array<string, Metric>, 2: Left} with the figures it was made of, each as sure as it was told, and what is left before advertising */
    public static function of(Ask $ask, AdFigures $figures): array
    {
        $told = $figures->totals(array_values(array_filter(['store_sales_net', ...self::COSTS], static fn (string $one): bool => array_all(MetricRegistry::get($one)->needs(), $ask->has(...)))));
        $not = Metric::unavailable(Unavailable::NOT_PERMITTED);
        $sale = $told['store_sales_net'] ?? $not;
        $parts = array_map(static fn (string $one): Part => Part::from($one, MetricRegistry::get($one)->label, MetricRegistry::get($one)->labelAr, $told[$one] ?? $not), self::COSTS);

        return [Contribution::of($sale, $parts), $told, Contribution::of($sale, array_slice($parts, 0, -1))];
    }
}
