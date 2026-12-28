<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Support\Metric;
use App\Models\ReportExport;

/** A file stands, with the figures of told facts that were asked for while it was made. */
final readonly class AReportWasMade
{
    /** @param  list<array{figure: string, companies: list<int>, from: string, to: string, currency: string, with_tax: bool, result: ?Metric, spoke: list<array<string, mixed>>, seen_to: array<string, int>}>  $figures */
    public function __construct(public ReportExport $report, public array $figures) {}
}
