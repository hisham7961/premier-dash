<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/** What has to be put in before a plan carries itself: how far its cash goes below nought. */
final class CapitalNeed
{
    public static function of(ProjectCase $case): Metric
    {
        $lowest = $case->lowestCash;
        $at = $lowest->money();

        return $at === null
            ? Metric::missingAs($lowest, $lowest->meta)
            : Metric::estimated($at->isNegative() ? $at->negated() : Money::zero($at->currency), (string) $lowest->basis, $lowest->meta, $lowest->basisAr);
    }
}
