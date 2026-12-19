<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

/**
 * A detector that reads at most so many rows, and will say when there were more.
 *
 * Truncation is not a detail. A detector's window moves on whether or not it read everything
 * in it, so a row dropped for being past the limit is never offered again — it is not a
 * delayed alert, it is a missing one. In normal running a ten-minute window holds a handful
 * of records and the limit never applies; it applies exactly when something has gone wrong,
 * after an outage or a bulk re-sync, which is when silence is least affordable.
 */
interface ReportsTruncation
{
    /** Whether the last detect() pass had more to read than it was allowed to. */
    public function truncated(): bool;
}
