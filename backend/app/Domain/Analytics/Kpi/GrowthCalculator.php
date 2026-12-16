<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\MetricDefinition;

/**
 * Period-over-period change for the dashboard's headline figures.
 *
 * **This class owns no arithmetic.** It used to: a second implementation of the same subtraction
 * and the same zero-baseline reasoning that `App\Domain\Intelligence\Delta` already held, written
 * earlier and drifted since. The two disagreed in two ways that mattered — `Delta` withholds the
 * change between two currencies with a stated reason where this one reached past `Money`'s own
 * guard and threw, and `Delta` publishes a percentage metric's movement in **points** where this
 * one had no points channel at all and would have published a percentage of a percentage. §8 of
 * the master prompt forbids exactly this: "never introduce duplicate financial calculation
 * engines".
 *
 * What is left here is the shape. The dashboard's headline has published
 * `{current, previous, change, percent}` since the first release and both clients read those four
 * keys; `Delta` publishes `{current, comparison, absolute, percent, points, direction,
 * favourable}`. So this maps one onto the other and adds the three `Delta` carries that the older
 * shape had no room for, which is additive and breaks no reader.
 *
 * `direction` was previously tucked inside the percent metric's `meta`, where a client had to
 * know to look for it, and was absent entirely when the percentage was withheld — so a figure
 * that fell against a zero baseline had no direction at all. It is a field now, and `Delta`
 * states it from the subtraction rather than from the percentage.
 */
class GrowthCalculator
{
    /**
     * @return array{current: Metric, previous: Metric, change: Metric, percent: Metric, points: Metric, direction: string, favourable: bool|null}
     */
    public function compare(Metric $current, Metric $previous, ?MetricDefinition $definition = null): array
    {
        $delta = Delta::between($current, $previous, $definition);

        return [
            'current' => $delta->current,
            'previous' => $delta->comparison,
            'change' => $delta->absolute,
            'percent' => $delta->percent,
            'points' => $delta->points,
            'direction' => $delta->direction,
            'favourable' => $delta->isFavourable(),
        ];
    }
}
