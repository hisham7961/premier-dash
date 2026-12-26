<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Runs;

use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Contracts\SaysWhatIsStopped;

/** The stops of the reading of a company, beside those that stand already. */
final readonly class StopsOfReading implements SaysWhatIsStopped
{
    public function __construct(private SaysWhatIsStopped $others, private Stops $reading) {}

    public function among(array $companies): array
    {
        $stopped = array_values(array_unique([...$this->others->among($companies), ...$this->reading->among($companies)]));
        sort($stopped);

        return $stopped;
    }
}
