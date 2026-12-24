<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Evidence;

use App\Models\StrategyEvidence;
use Illuminate\Support\Collection;

/** The evidence of one record as one reader may see it. That something was left out is said; what it was is not. */
final readonly class EvidenceRead
{
    /** @param  Collection<int, StrategyEvidence>  $rows  each with its `role` to the record, the days it was last seen, and `stale` where it was corrected or is out of date. One that is several things to the record is there for each */
    public function __construct(public Collection $rows, public bool $withheld) {}
}
