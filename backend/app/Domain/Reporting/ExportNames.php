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
        'workforce_result' => ['en' => 'Result of an AI employee', 'ar' => 'نتيجة موظف ذكي'],
        'workforce_costs' => ['en' => 'Costs of an AI office', 'ar' => 'تكاليف مكتب الموظفين الأذكياء'],
        'enterprise_view' => ['en' => 'Page of the connectivity center', 'ar' => 'صفحة من مركز التكاملات والذكاء التشغيلي'],
        'strategy_brief' => ['en' => 'Brief of the strategic center', 'ar' => 'موجز المركز الاستراتيجي'],
        'strategy_research' => ['en' => 'Findings of the research', 'ar' => 'نتائج البحث'],
        'transfer_pricing_workpaper' => ['en' => 'Transfer pricing file', 'ar' => 'ملف تسعير المعاملات'],
        'compliance_report' => ['en' => 'Compliance report', 'ar' => 'تقرير الامتثال'],
        'own_books' => ['en' => 'Statement out of the books kept here', 'ar' => 'قائمة من الدفاتر المحفوظة هنا'],
        'combined_view' => ['en' => 'Combined view of a group', 'ar' => 'عرض مجمّع لمجموعة'],
        'formal_consolidation' => ['en' => 'Formal consolidation of a group', 'ar' => 'توحيد رسمي لمجموعة'],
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
        $title = $export->filters['title'] ?? null;

        // A page that was taken away has the title it had, in both languages.
        if (is_array($title) && is_string($title['en'] ?? null) && is_string($title['ar'] ?? null)) {
            return ['en' => $title['en'], 'ar' => $title['ar']];
        }

        // A report somebody put together has the one name they gave it.
        return is_string($given) && $given !== ''
            ? ['en' => $given, 'ar' => $given]
            : self::VIEWS[$export->filters['view'] ?? ''] ?? ['en' => 'Figures you chose', 'ar' => 'أرقام اخترتها'];
    }

    /**
     * What the file is saved as, before its ending, for whoever is taking it in this language.
     *
     * A report of the catalogue is saved by its key. The views of a screen all share one, so each goes
     * by its own words, without what a file system does not take in a name.
     */
    public static function file(ReportExport $export, string $locale): string
    {
        $key = (string) $export->report_key;
        $said = $key === ReportRunner::AD_HOC ? self::of($export)[$locale === 'ar' ? 'ar' : 'en'] : $key;
        $name = trim((string) preg_replace('/[\\s\\/\\\\:*?"<>|%\\p{Cc}\\p{Cf}]+/u', ' ', $said), ' .');

        return mb_substr($name === '' ? $key : $name, 0, 80).'-'.$export->created_at?->format('Y-m-d');
    }
}
