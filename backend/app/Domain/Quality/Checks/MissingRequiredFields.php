<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

/**
 * A field a model cannot be mirrored without. Always a confirmed discrepancy — see
 * {@see MissingFields} for why this is a different condition from a missing optional field.
 */
final class MissingRequiredFields extends MissingFields
{
    public function key(): string
    {
        return 'missing_required_fields';
    }

    protected function tier(): string
    {
        return 'required';
    }

    protected function label(): string
    {
        return 'Missing required fields';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Grant the integration user read access to the field in Odoo, or check whether '
                .'this Odoo version names it something else — a required field absent on a '
                .'supported version is a gap in this platform\'s registry and should be reported.',
            'ar' => 'امنح مستخدم التكامل صلاحية قراءة الحقل داخل أودو، أو تحقّق هل يسمّيه هذا '
                .'الإصدار باسم آخر — فالحقل المطلوب الغائب في إصدار مدعوم ثغرةٌ في سجل هذه المنصة '
                .'وينبغي الإبلاغ عنها.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.discover';
    }
}
