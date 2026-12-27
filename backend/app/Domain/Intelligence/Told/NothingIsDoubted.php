<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Intelligence\MetricDefinition;

/** Until somebody looks after contradictions and changed sources, none is known. */
final class NothingIsDoubted implements SaysWhatIsDoubted
{
    public function of(Telling $telling, MetricDefinition $figure, string $start, string $end): array
    {
        return [];
    }
}
