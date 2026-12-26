<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Intelligence\MetricDefinition;

/** The figures of one area. A class of this folder whose name begins with `Of` is found by its name; there is no list to add to. */
interface MetricsOfAnArea
{
    /** @return list<MetricDefinition> */
    public static function all(): array;
}
