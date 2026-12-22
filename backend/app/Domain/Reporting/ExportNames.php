<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Models\ReportExport;

/**
 * What a produced file is called in a list of them, in the words its own heading uses.
 */
final class ExportNames
{
    /** The screens whose rows a reader can take away as they stand, by the `view` on the export. */
    private const VIEWS = [
        'what_if_scenarios' => ScenarioView::TITLE,
        'budget_variance' => BudgetView::TITLE,
        'reorder' => ReorderView::TITLE,
        'audit_findings' => ['en' => 'Findings of the checks on the books', 'ar' => 'نتائج فحوص الدفاتر'],
        'transfer_pricing_workpaper' => ['en' => 'Transfer pricing file', 'ar' => 'ملف تسعير المعاملات'],
        'compliance_report' => ['en' => 'Compliance report', 'ar' => 'تقرير الامتثال'],
    ];

    /** @return array{en: string, ar: string} */
    public static function of(ReportExport $export): array
    {
        $key = (string) $export->report_key;

        if (ReportPackages::has($key)) {
            return ReportPackages::label($key);
        }

        if (ReportCatalogue::has($key)) {
            $report = ReportCatalogue::get($key);

            return ['en' => $report->label, 'ar' => $report->labelAr];
        }

        if ($key !== ReportRunner::AD_HOC) {
            return ['en' => 'A report that is no longer offered', 'ar' => 'تقرير لم يعد متاحاً'];
        }

        $given = $export->filters['report_name'] ?? null;

        // A report somebody put together has the one name they gave it.
        return is_string($given) && $given !== ''
            ? ['en' => $given, 'ar' => $given]
            : self::VIEWS[$export->filters['view'] ?? ''] ?? ['en' => 'Figures you chose', 'ar' => 'أرقام اخترتها'];
    }
}
