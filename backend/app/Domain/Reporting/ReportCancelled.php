<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use RuntimeException;

/**
 * The reader asked for this report to stop, and it has.
 *
 * Thrown from inside the row stream at a chunk boundary, so the writer unwinds, the partial
 * file is deleted and the row is marked cancelled. It is not a failure: nothing went wrong,
 * and an export history that files it under "failed" teaches the owner to distrust the word.
 */
final class ReportCancelled extends RuntimeException {}
