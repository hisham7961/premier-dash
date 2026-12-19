<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

/**
 * A field that exists on some Odoo versions and not this one. A warning, never a discrepancy — see
 * {@see MissingFields}.
 */
final class MissingOptionalFields extends MissingFields
{
    public function key(): string
    {
        return 'missing_optional_fields';
    }

    protected function tier(): string
    {
        return 'optional';
    }

    protected function label(): string
    {
        return 'Missing optional fields';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Usually nothing: the platform asks for several spellings of the same field '
                .'because Odoo has renamed them between versions, and finds the one this database '
                .'has. Install the module that adds the field only if a figure you want depends on '
                .'it — the figures say which, by name, where they are unavailable.',
            'ar' => 'غالباً لا شيء: فالمنصة تطلب عدة تسميات للحقل نفسه لأن أودو غيّر أسماءها بين '
                .'الإصدارات، وتجد التسمية التي لدى قاعدة البيانات هذه. ولا تثبّت الوحدة المضيفة '
                .'للحقل إلا إن كان رقم تريده يعتمد عليه — والأرقام تسمّي ذلك صراحةً حيث تكون غير متاحة.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.discover';
    }
}
