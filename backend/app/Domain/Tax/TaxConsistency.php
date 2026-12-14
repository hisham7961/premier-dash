<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\CompanyTaxSetting;
use Illuminate\Support\Facades\DB;

/**
 * Where the owner's statement about tax and Odoo's record of it disagree.
 *
 * The brief's rule is the whole reason this class exists: *a local setting that identifies a
 * company as non-tax-registered must not silently erase tax amounts actually recorded in
 * Odoo. Flag inconsistencies for review.* The temptation in a reporting tool is to let the
 * setting win, because then every screen is tidy. That hides the one thing worth knowing —
 * that the books and the owner's understanding of them have come apart.
 *
 * So nothing here changes a figure. Each finding names what was expected, what was recorded,
 * and the evidence for both, in English and Arabic, and the reports go on showing what Odoo
 * posted.
 *
 * A finding is not an error. Several are perfectly ordinary for a business that registered
 * part-way through a year, and the owner is the one who decides which matter.
 */
final class TaxConsistency
{
    /** Odoo recorded tax on a company the owner has marked as not registered. */
    public const RECORDED_WHILE_NOT_REGISTERED = 'recorded_tax_while_not_registered';

    /** The owner says registered, and Odoo recorded no tax at all in the period. */
    public const NONE_RECORDED_WHILE_REGISTERED = 'no_tax_recorded_while_registered';

    /** Tax was recorded on days before the registration the owner recorded began. */
    public const RECORDED_BEFORE_REGISTRATION = 'tax_recorded_before_registration';

    /** The owner's registration number is not one Odoo holds on any fiscal position. */
    public const REGISTRATION_NUMBER_UNKNOWN_TO_ODOO = 'registration_number_unknown_to_odoo';

    /** Taxes that have been used but never assigned a reporting category. */
    public const UNMAPPED_TAXES = 'taxes_without_a_reporting_category';

    /** A tax recorded at zero, which Odoo cannot tell apart from an exemption. */
    public const AMBIGUOUS_ZERO_RATE = 'zero_rate_not_yet_distinguished';

    public function __construct(
        private readonly CompanyContext $companies,
    ) {}

    /**
     * Every finding for the companies in context, over one period.
     *
     * @return list<array{
     *     code: string,
     *     severity: string,
     *     company_id: int,
     *     company: string,
     *     title: string,
     *     title_ar: string,
     *     detail: string,
     *     detail_ar: string,
     *     evidence: array<string, mixed>
     * }>
     */
    public function findings(DateRange $range): array
    {
        $findings = [];

        foreach ($this->companies->companies() as $company) {
            foreach ($this->forCompany((int) $company->id, (string) $company->name, $range) as $finding) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    /** @return list<array<string, mixed>> */
    private function forCompany(int $companyId, string $name, DateRange $range): array
    {
        $settings = CompanyTaxSetting::forCompany($companyId);
        $recorded = $this->recordedTax($companyId, $range);
        $out = [];

        if ($settings->registration_state === CompanyTaxSetting::NOT_REGISTERED && $recorded['lines'] > 0) {
            $out[] = $this->finding(
                self::RECORDED_WHILE_NOT_REGISTERED, 'high', $companyId, $name,
                'Tax is recorded for a company marked as not registered',
                'توجد ضريبة مسجَّلة على شركة محدَّدة كغير مسجَّلة ضريبياً',
                "Odoo posted {$recorded['lines']} tax line(s) in this period for {$name}, which the settings describe as not registered for tax. The recorded amounts are shown as posted; the setting has not been applied to them.",
                "سجَّل أودو {$recorded['lines']} سطراً ضريبياً في هذه الفترة لـ«{$name}»، وهي محدَّدة في الإعدادات كغير مسجَّلة ضريبياً. تُعرض المبالغ كما سُجِّلت، ولم يُطبَّق الإعداد عليها.",
                $recorded,
            );
        }

        if ($settings->registration_state === CompanyTaxSetting::REGISTERED && $recorded['lines'] === 0) {
            $out[] = $this->finding(
                self::NONE_RECORDED_WHILE_REGISTERED, 'medium', $companyId, $name,
                'No tax was recorded for a registered company',
                'لا توجد ضريبة مسجَّلة لشركة مسجَّلة ضريبياً',
                "{$name} is marked as registered for tax, and Odoo recorded no tax at all in this period. That is ordinary for a period of only zero-rated or exempt supplies, and worth checking otherwise.",
                "«{$name}» محدَّدة كمسجَّلة ضريبياً، ولم يسجِّل أودو أي ضريبة في هذه الفترة. هذا معتاد في فترة مبيعاتها كلها بنسبة صفر أو معفاة، ويستحق المراجعة فيما عدا ذلك.",
                $recorded,
            );
        }

        if ($settings->registration_state === CompanyTaxSetting::REGISTERED && $settings->registered_from !== null) {
            $before = $this->recordedTax($companyId, $range, before: $settings->registered_from->toDateString());

            if ($before['lines'] > 0) {
                $out[] = $this->finding(
                    self::RECORDED_BEFORE_REGISTRATION, 'high', $companyId, $name,
                    'Tax is recorded before the registration date',
                    'توجد ضريبة مسجَّلة قبل تاريخ التسجيل',
                    "Odoo posted {$before['lines']} tax line(s) dated before {$settings->registered_from->toDateString()}, the date the settings give for {$name}'s registration. Either the date or the documents need review.",
                    "سجَّل أودو {$before['lines']} سطراً ضريبياً بتاريخ سابق لـ{$settings->registered_from->toDateString()}، وهو تاريخ التسجيل المحدَّد لـ«{$name}» في الإعدادات. يحتاج التاريخ أو المستندات إلى مراجعة.",
                    $before,
                );
            }
        }

        if ($settings->registration_number !== null && $settings->registration_number !== '') {
            $known = DB::table('fiscal_positions')
                ->where('company_id', $companyId)
                ->whereNull('removed_at')
                ->whereNotNull('foreign_vat')
                ->pluck('foreign_vat')
                ->all();

            if ($known !== [] && ! in_array($settings->registration_number, $known, true)) {
                $out[] = $this->finding(
                    self::REGISTRATION_NUMBER_UNKNOWN_TO_ODOO, 'medium', $companyId, $name,
                    'The registration number is not one Odoo holds',
                    'رقم التسجيل غير موجود في أودو',
                    "The settings give a tax registration number for {$name} that none of its fiscal positions in Odoo carries. Both are kept; neither has been changed.",
                    "تُعطي الإعدادات رقم تسجيل ضريبي لـ«{$name}» لا يحمله أي وضع ضريبي لها في أودو. يُحتفظ بالاثنين، ولم يُغيَّر أيٌّ منهما.",
                    ['known_to_odoo' => count($known)],
                );
            }
        }

        $unmapped = $this->unmappedTaxes($companyId);

        if ($unmapped['count'] > 0) {
            $out[] = $this->finding(
                self::UNMAPPED_TAXES, 'low', $companyId, $name,
                'Some taxes have no reporting category yet',
                'بعض الضرائب بلا فئة تقريرية بعد',
                "{$unmapped['count']} of {$name}'s taxes have not been assigned a reporting category. Their amounts are reported, grouped as not categorised, until one is chosen.",
                "لم تُسنَد فئة تقريرية إلى {$unmapped['count']} من ضرائب «{$name}». تُعرَض مبالغها ضمن «غير مصنّف» إلى أن تُختار فئة.",
                $unmapped,
            );
        }

        $ambiguous = $this->ambiguousZeroRates($companyId);

        if ($ambiguous['count'] > 0) {
            $out[] = $this->finding(
                self::AMBIGUOUS_ZERO_RATE, 'low', $companyId, $name,
                'A zero rate has not been distinguished from an exemption',
                'لم يُميَّز بعد بين النسبة الصفرية والإعفاء',
                "{$ambiguous['count']} of {$name}'s taxes are recorded at exactly zero. Odoo does not distinguish a zero-rated supply from an exempt one, so this report cannot either until the category is chosen.",
                "{$ambiguous['count']} من ضرائب «{$name}» مسجَّلة بنسبة صفر تماماً. لا يميّز أودو بين التوريد بنسبة صفر والتوريد المعفى، ولا يستطيع هذا التقرير التمييز بينهما قبل اختيار الفئة.",
                $ambiguous,
            );
        }

        return $out;
    }

    /**
     * What Odoo actually posted. `before` narrows it to documents dated earlier than a day,
     * which is how a registration date is checked against the books.
     *
     * @return array{lines: int, amount: string, currency: ?string}
     */
    private function recordedTax(int $companyId, DateRange $range, ?string $before = null): array
    {
        $query = DB::table('invoice_taxes')
            ->where('company_id', $companyId)
            ->whereNull('removed_at')
            ->where('move_state', 'posted');

        if ($before !== null) {
            $query->whereNotNull('invoice_date')->where('invoice_date', '<', $before);
        } else {
            $query->whereBetween('invoice_date', [$range->start->toDateString(), $range->end->toDateString()]);
        }

        $row = $query->selectRaw('count(*) as lines, coalesce(sum(tax_amount_company::numeric * sign), 0) as amount')
            ->first();

        return [
            'lines' => (int) ($row->lines ?? 0),
            // A string, because this is money and no float touches it on the way out.
            'amount' => (string) ($row->amount ?? '0'),
            'currency' => DB::table('companies')->where('id', $companyId)->value('currency_code'),
        ];
    }

    /** @return array{count: int, names: list<string>} */
    private function unmappedTaxes(int $companyId): array
    {
        $names = DB::table('taxes')
            ->leftJoin('tax_category_assignments', 'tax_category_assignments.tax_id', '=', 'taxes.id')
            ->where('taxes.company_id', $companyId)
            ->whereNull('taxes.removed_at')
            ->where('taxes.active', true)
            ->whereNull('tax_category_assignments.id')
            ->orderBy('taxes.sequence')
            ->limit(20)
            ->pluck('taxes.name')
            ->all();

        return ['count' => count($names), 'names' => array_map(strval(...), $names)];
    }

    /** @return array{count: int, names: list<string>} */
    private function ambiguousZeroRates(int $companyId): array
    {
        $names = DB::table('taxes')
            ->leftJoin('tax_category_assignments', 'tax_category_assignments.tax_id', '=', 'taxes.id')
            ->where('taxes.company_id', $companyId)
            ->whereNull('taxes.removed_at')
            ->where('taxes.active', true)
            ->where('taxes.classification', TaxClassification::ZERO_OR_EXEMPT)
            ->whereNull('tax_category_assignments.id')
            ->orderBy('taxes.sequence')
            ->limit(20)
            ->pluck('taxes.name')
            ->all();

        return ['count' => count($names), 'names' => array_map(strval(...), $names)];
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array<string, mixed>
     */
    private function finding(
        string $code,
        string $severity,
        int $companyId,
        string $company,
        string $title,
        string $titleAr,
        string $detail,
        string $detailAr,
        array $evidence,
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'company_id' => $companyId,
            'company' => $company,
            'title' => $title,
            'title_ar' => $titleAr,
            'detail' => $detail,
            'detail_ar' => $detailAr,
            'evidence' => $evidence,
        ];
    }
}
