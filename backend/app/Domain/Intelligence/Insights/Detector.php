<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Models\User;

/**
 * One question asked of the data, answered the same way every time.
 *
 * A detector returns insights, an empty list, or an `Unavailable` — and the third is not a
 * failure. *"Reports with insufficient or unsupported source data must clearly state their
 * availability limitations"* applies here most of all, because an insight list is read as
 * "nothing is wrong" when it is empty. A detector that cannot run because there are four days
 * of history says so, and the screen says so, rather than contributing silence that reads as
 * reassurance.
 */
interface Detector
{
    /** Stable identifier. It appears in stored dismissals and in the API. */
    public function key(): string;

    /** The permission a reader needs for this to be computed at all. */
    public function permission(): ?string;

    /**
     * Run it.
     *
     * @return list<Insight>|Unavailable
     */
    public function detect(MetricContext $context, User $user): array|Unavailable;
}
