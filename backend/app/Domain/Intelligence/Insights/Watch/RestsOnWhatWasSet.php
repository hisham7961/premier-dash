<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Kpi\MetricContext;

/**
 * A detector that measures whatever somebody set a budget or a target on.
 *
 * Which books have to be read for it follows from what was set, so that a late reading of purchases does not
 * keep it from judging a budget of sales.
 */
interface RestsOnWhatWasSet
{
    /** @return array<string, string> each figure that is measured in these days, and the source it is read from */
    public function restsOn(MetricContext $context): array;

    /** @param  list<string>  $figures  that are not measured this time */
    public function leavingOut(array $figures): static;
}
