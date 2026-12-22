<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Domain\Tax\TaxConsistency;
use App\Models\CompanyTaxSetting;

/**
 * Where the owner's statement about tax and Odoo's record of it disagree.
 *
 * This check owns no arithmetic. `TaxConsistency` already answers exactly this question for
 * the Tax screens — a company marked not registered with tax posted against it, tax dated
 * before a registration began, a registration number Odoo has never heard of — and it answers
 * it from the same records. Reimplementing any of that here would put two definitions of
 * "registered" in the codebase, which is the duplication this project forbids.
 *
 * So the audit asks the tax engine and reports what it says. One consequence worth stating:
 * the Tax screen and the assistant's audit cannot disagree about tax, because there is one
 * engine and this is a second reader of it.
 */
final class TaxSettingsAgreement extends CompanyCheck
{
    private const UNSTATED = [
        'Nobody has said whether this company is registered for tax, so its recorded tax could not be compared with a registration.',
        'لم يذكر أحد إن كانت هذه الشركة مسجَّلة ضريبياً، فتعذّرت مقارنة ضريبتها المسجَّلة بأي تسجيل.',
    ];

    public function __construct(private readonly TaxConsistency $consistency) {}

    public function key(): string
    {
        return 'tax_settings_agreement';
    }

    public function title(): array
    {
        return self::said('Tax settings agree with what Odoo recorded', 'اتساق إعدادات الضريبة مع سجلات أودو');
    }

    public function method(): array
    {
        return self::said(
            "The Tax Centre's own consistency engine is run over the period: a company "
                .'marked not registered with tax posted against it, a registered company with no '
                .'tax at all, tax dated before registration began, a registration number no '
                .'fiscal position carries, taxes with no reporting category, and zero-rated lines '
                .'Odoo cannot tell from exempt ones.',
            'يُشغَّل محرّك الاتساق الخاص بمركز الضرائب على المدة: شركة محدَّدة كغير مسجَّلة '
                .'وعليها ضريبة مُرحَّلة، وشركة مسجَّلة بلا أي ضريبة، وضريبة بتاريخ سابق لبدء '
                .'التسجيل، ورقم تسجيل لا يحمله أي وضع ضريبي، وضرائب بلا تصنيف تقريري، وسطور '
                .'بنسبة صفر لا يميّزها أودو عن المعفاة.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Decide which side is right. If the setting is out of date, correct the registration details or the tax category in the tax settings. If the documents are wrong, correct them in Odoo. Neither has been changed for you.',
            'حدِّد أي الجانبين صحيح. فإن كان الإعداد قديماً فصحّح بيانات التسجيل أو فئة الضريبة في إعدادات الضرائب. وإن كانت المستندات هي الخاطئة فصحّحها في أودو. ولم يُغيَّر أيٌّ منهما نيابةً عنك.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('taxes', 'invoice_taxes')) {
            return CheckResult::notChecked(self::said(
                'Tax records have never been synchronised, so the settings cannot be compared against them.',
                'لم تُزامَن السجلات الضريبية قط، فلا يمكن مقارنة الإعدادات بها.',
            ), CheckResult::NEVER_SYNCHRONISED);
        }

        $settings = CompanyTaxSetting::forCompany($books->companyId);
        $unstated = $settings->registration_state === CompanyTaxSetting::UNKNOWN;
        $findings = $this->consistency->findingsFor($books->companyId, $books->range);
        $lines = $books->during($books->table('invoice_taxes', 't'), 't.invoice_date')->where('t.move_state', 'posted')->count();
        $taxes = $books->table('taxes', 't')->where('t.active', true)->count();
        // The settings themselves are one of the records read.
        $examined = 1 + $lines + $taxes;
        $figures = ['tax_disagreements' => count($findings), 'tax_lines_examined' => $lines, 'taxes_examined' => $taxes];

        // Two sides are compared here, and an owner who has said nothing has given only one.
        if ($findings === [] && $unstated) {
            return $lines > 0
                ? CheckResult::notChecked(self::said(...self::UNSTATED), CheckResult::NOT_CLASSIFIED)
                : self::nothing(
                    'No tax was recorded in this period, and nobody has said whether the company is registered for tax, so there is nothing to compare.',
                    'لم تُسجَّل ضريبة في هذه الفترة، ولم يذكر أحد إن كانت الشركة مسجَّلة ضريبياً، فلا شيء يُقارَن.',
                );
        }

        if ($findings === []) {
            return CheckResult::clean($examined, $figures);
        }

        $evidence = array_map(static fn (array $finding): array => [
            'kind' => 'tax_setting',
            'condition' => (string) $finding['code'],
            // No document stands behind a setting, so there is no reference to give.
            'reference' => '',
            'company_id' => $books->companyId,
            'title' => (string) $finding['title'],
            'title_ar' => (string) $finding['title_ar'],
            'detail' => (string) $finding['detail'],
            'detail_ar' => (string) $finding['detail_ar'],
            'date' => null,
            'amount' => null,
            'currency' => null,
            'note' => (string) $finding['title'],
            'note_ar' => (string) $finding['title_ar'],
            'values' => self::facts($finding, $settings),
            'record_id' => null,
            'odoo_id' => null,
            // A setting is one fact about a company, not one a month.
            'identity' => 'tax_setting|'.$finding['code'],
            'months' => $books->months(),
            'month_by_month' => true,
            'link' => null,
        ], array_slice($findings, 0, $books->evidenceLimit));

        return CheckResult::found(
            examined: $examined,
            affected: count($findings),
            evidence: $evidence,
            evidenceCapped: count($findings) > $books->evidenceLimit,
            figures: $figures,
            affectedPeriods: $books->months(),
            unjudged: $unstated ? [self::leftOut(true, ...self::UNSTATED)] : [],
        );
    }

    /**
     * What the tax engine counted, and the day it counted from where there is one.
     *
     * @param  array<string, mixed>  $finding
     * @return list<array<string, mixed>>
     */
    private static function facts(array $finding, CompanyTaxSetting $settings): array
    {
        $counted = $finding['evidence'];
        $examples = $counted['examples'] ?? [];

        return Fact::held([
            Fact::count('Tax lines recorded', 'السطور الضريبية المسجَّلة', $counted['lines'] ?? null),
            Fact::money('Tax recorded', 'الضريبة المسجَّلة', $counted['amount'] ?? null, $counted['currency'] ?? null),
            Fact::date('Registered from', 'مسجَّلة منذ', $finding['code'] === TaxConsistency::RECORDED_BEFORE_REGISTRATION ? $settings->registered_from?->toDateString() : null),
            Fact::date('Registered until', 'مسجَّلة حتى', $finding['code'] === TaxConsistency::RECORDED_AFTER_REGISTRATION_LAPSED ? $settings->registered_until?->toDateString() : null),
            Fact::count('Taxes concerned', 'الضرائب المعنيّة', $counted['count'] ?? null),
            Fact::text(
                count($examples) < ($counted['count'] ?? 0) ? 'Some of them' : 'Which ones',
                count($examples) < ($counted['count'] ?? 0) ? 'بعضها' : 'أسماؤها',
                $examples === [] ? null : implode(', ', $examples),
            ),
            Fact::count('Registration numbers Odoo holds', 'أرقام التسجيل الموجودة في أودو', $counted['known_to_odoo'] ?? null),
        ]);
    }
}
