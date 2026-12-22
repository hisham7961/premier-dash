<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Evidence;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Models\ComplianceEvidence;

/** What a paper was relied on for: the area it belongs to, its name, and what sort of thing it is. */
final readonly class Supported
{
    /** What has to be loaded to say it. */
    public const WITH = [
        'record', 'requirement', 'assessment.requirement', 'step.run', 'test.control', 'failure.control', 'notice.record',
    ];

    private function __construct(
        public string $module,
        public string $title,
        public string $titleAr,
        public string $sort,
        public string $sortAr,
    ) {}

    public static function by(ComplianceEvidence $row): self
    {
        [$thing, $sort, $sortAr] = match (true) {
            $row->record !== null => [$row->record, 'An entry', 'قيد في سجل'],
            $row->requirement !== null => [$row->requirement, 'A requirement', 'متطلب'],
            $row->assessment !== null => [$row->assessment->requirement, 'An assessment', 'تقييم'],
            $row->test !== null => [$row->test->control, 'A test of a control', 'اختبار ضابط'],
            $row->failure !== null => [$row->failure->control, 'A failure put right', 'معالجة إخفاق'],
            $row->notice !== null => [$row->notice->record, 'A notice given', 'تسليم إشعار'],
            default => [$row->step, 'A step of a workflow', 'خطوة في مسار عمل'],
        };

        $title = (string) ($thing?->label ?? $thing?->title);

        return new self(
            (string) ($thing?->module_key ?? ($row->step === null ? ComplianceModuleRegistry::INTERNAL_CONTROLS : ComplianceModuleRegistry::COMPLIANCE_WORKFLOWS)),
            $title,
            (string) ($thing?->label_ar ?? $thing?->title_ar ?? $title),
            $sort,
            $sortAr,
        );
    }
}
