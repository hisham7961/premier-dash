<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Jobs\RunReportExport;
use App\Models\ReportExport;
use App\Models\User;

/**
 * Whoever can put a file together that the catalogue of reports does not know, out of nothing but its row.
 *
 * A worker has the row and the person who asked. {@see RunReportExport} finds the maker of the file by the
 * row, asks it whether that person may still have it, and only then lets it write.
 */
interface MadeLater
{
    public function makes(ReportExport $export): bool;

    /** Asked again when the file is written, because it can have waited longer than a permission lasted. */
    public function isStillTheirs(ReportExport $export, User $reader): bool;

    /** Writes the file into the row it was asked for with. */
    public function finish(ReportExport $export, User $reader): void;
}
