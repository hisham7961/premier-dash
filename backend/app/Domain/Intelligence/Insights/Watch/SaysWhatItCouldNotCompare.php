<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

/** A detector that goes through members of a list and knows of which of them it cannot say anything. */
interface SaysWhatItCouldNotCompare
{
    /** @return list<string> the subjects a finding about them would carry, after `detect()` */
    public function notCompared(): array;
}
