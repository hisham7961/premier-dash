<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Intelligence\MetricDefinition;

/**
 * What else keeps a figure over told facts from being sure: two that contradict each other, a field a source no longer
 * tells, a word nobody described. Only what this one figure rests on counts for it.
 */
interface SaysWhatIsDoubted
{
    /** @return list<Doubt> about these days, both included */
    public function of(Telling $telling, MetricDefinition $figure, string $start, string $end): array;
}
