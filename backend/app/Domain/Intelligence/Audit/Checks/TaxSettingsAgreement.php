<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Tax\TaxConsistency;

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
final class TaxSettingsAgreement implements LedgerCheck
{
    public function __construct(private readonly TaxConsistency $consistency) {}

    public function key(): string
    {
        return 'tax_settings_agreement';
    }

    public function title(): array
    {
        return ['en' => 'Tax settings agree with what Odoo recorded', 'ar' => 'اتساق إعدادات الضريبة مع سجلات أودو'];
    }

    public function method(): array
    {
        return [
            'en' => "The Tax Centre's own consistency engine is run over the period: a company "
                .'marked not registered with tax posted against it, a registered company with no '
                .'tax at all, tax dated before registration began, a registration number no '
                .'fiscal position carries, taxes with no reporting category, and zero-rated lines '
                .'Odoo cannot tell from exempt ones.',
            'ar' => 'يُشغَّل محرّك الاتساق الخاص بمركز الضرائب على المدة: شركة محدَّدة كغير مسجَّلة '
                .'وعليها ضريبة مُرحَّلة، وشركة مسجَّلة بلا أي ضريبة، وضريبة بتاريخ سابق لبدء '
                .'التسجيل، ورقم تسجيل لا يحمله أي وضع ضريبي، وضرائب بلا تصنيف تقريري، وسطور '
                .'بنسبة صفر لا يميّزها أودو عن المعفاة.',
        ];
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    public function examine(AuditScope $scope): CheckResult
    {
        if (! Freshness::hasEverSynced(['taxes', 'invoice_taxes'], $scope->companyIds)) {
            return CheckResult::notChecked([
                'en' => 'Tax records have never been synchronised, so the settings cannot be '
                    .'compared against them.',
                'ar' => 'لم تُزامَن السجلات الضريبية قط، فلا يمكن مقارنة الإعدادات بها.',
            ]);
        }

        $findings = $this->consistency->findings($scope->range);

        if ($findings === []) {
            return CheckResult::clean(count($scope->companyIds));
        }

        $evidence = [];

        foreach (array_slice($findings, 0, $scope->evidenceLimit) as $finding) {
            $evidence[] = [
                'kind' => 'tax_setting',
                'reference' => (string) ($finding['code'] ?? ''),
                'company_id' => (int) ($finding['company_id'] ?? 0),
                'title' => (string) ($finding['title'] ?? ''),
                'title_ar' => (string) ($finding['title_ar'] ?? ''),
                'detail' => (string) ($finding['detail'] ?? ''),
                'detail_ar' => (string) ($finding['detail_ar'] ?? ''),
            ];
        }

        return CheckResult::found(
            examined: count($scope->companyIds),
            affected: count($findings),
            evidence: $evidence,
            evidenceCapped: count($findings) > $scope->evidenceLimit,
            figures: [
                'tax_disagreements' => count($findings),
                'companies_examined' => count($scope->companyIds),
            ],
        );
    }
}
