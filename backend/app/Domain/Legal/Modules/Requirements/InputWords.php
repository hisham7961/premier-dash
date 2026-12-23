<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Simulation\SuppositionName;

/**
 * What a rule reads and what a registration is, in words a person knows.
 *
 * A sentence that says "employee_count is not recorded" has told its reader about a database.
 */
final class InputWords
{
    /** @var array<string, array{0: string, 1: string}> */
    private const FACTS = [
        LegalFactKey::SHAREHOLDER => ['shareholders', 'المساهمون'],
        LegalFactKey::ULTIMATE_BENEFICIAL_OWNER => ['beneficial owners', 'المستفيدون الحقيقيون'],
        LegalFactKey::DIRECTOR => ['directors', 'أعضاء الإدارة'],
        LegalFactKey::BANK_ACCOUNT => ['bank accounts', 'الحسابات البنكية'],
        LegalFactKey::ACCOUNTING_SOURCE => ['accounting source', 'المصدر المحاسبي'],
        LegalFactKey::ASSIGNED_ADVISOR => ['adviser', 'المستشار'],
        LegalFactKey::LICENSED_ACTIVITY => ['licensed activity', 'النشاط المرخّص'],
        LegalFactKey::ACTUAL_ACTIVITY => ['activity carried on', 'النشاط الممارَس'],
        LegalFactKey::MARKET => ['markets', 'الأسواق'],
        LegalFactKey::CUSTOMER_COUNTRY => ['customer countries', 'دول العملاء'],
        LegalFactKey::SUPPLIER_COUNTRY => ['supplier countries', 'دول المورّدين'],
        LegalFactKey::EMPLOYEE_COUNT => ['number of employees', 'عدد الموظفين'],
        LegalFactKey::TAX_CLASSIFICATION => ['tax classification', 'التصنيف الضريبي'],
        LegalFactKey::TAX_RESIDENCY => ['tax residence', 'الإقامة الضريبية'],
        LegalFactKey::REGISTERED_ADDRESS => ['registered address', 'العنوان المسجَّل'],
        LegalFactKey::FISCAL_PERIOD => ['fiscal year', 'السنة المالية'],
        LegalFactKey::LICENCE => ['licences', 'الرخص'],
        LegalFactKey::CERTIFICATE => ['certificates', 'الشهادات'],
        LegalFactKey::RELATED_PARTY => ['related parties', 'الأطراف ذات العلاقة'],
        LegalFactKey::SHARE_CAPITAL => ['share capital', 'رأس المال'],
        LegalFactKey::HAS_NONE => ['what it does not have', 'ما ليس لديه'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const REGISTRATIONS = [
        'vat' => ['VAT', 'ضريبة القيمة المضافة'],
        'gst' => ['GST', 'ضريبة السلع والخدمات'],
        'sales_tax' => ['sales tax', 'ضريبة المبيعات'],
        'customs' => ['customs', 'الجمارك'],
        'excise' => ['excise', 'الضريبة الانتقائية'],
        'payroll' => ['payroll', 'الرواتب'],
        'social_insurance' => ['social insurance', 'التأمينات الاجتماعية'],
        'commercial_licence' => ['commercial licence', 'الرخصة التجارية'],
        'chamber_of_commerce' => ['chamber of commerce', 'غرفة التجارة'],
        'digital_services' => ['digital services', 'الخدمات الرقمية'],
    ];

    /**
     * @param  list<string>  $keys
     * @return array{en: string, ar: string}
     */
    public static function facts(array $keys): array
    {
        return self::listed($keys, self::FACTS);
    }

    /**
     * @param  list<string>  $kinds
     * @return array{en: string, ar: string}
     */
    public static function registrations(array $kinds): array
    {
        return self::listed($kinds, self::REGISTRATIONS);
    }

    /**
     * What a rule could not read, by the name of the fact behind each input, and by what it is
     * called where it is something else: how a service is classed, or a figure out of the books.
     *
     * @param  array<string, mixed>  $declared  The rule version's own inputs.
     * @param  array<string, string>|list<string>  $gaps
     * @return array{en: string, ar: string}
     */
    public static function missing(array $declared, array $gaps): array
    {
        [$en, $ar] = SuppositionName::listed(array_map(static function (string $name) use ($declared): array {
            $input = is_array($declared[$name] ?? null) ? $declared[$name] : [];

            return self::FACTS[(string) ($input['fact_key'] ?? '')] ?? SuppositionName::called($name, $input);
        }, array_is_list($gaps) ? $gaps : array_keys($gaps)));

        return ['en' => $en, 'ar' => $ar];
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, array{0: string, 1: string}>  $words
     * @return array{en: string, ar: string}
     */
    private static function listed(array $keys, array $words): array
    {
        $plain = static fn (string $key): string => str_replace('_', ' ', $key);

        return [
            'en' => implode(', ', array_map(static fn (string $key): string => $words[$key][0] ?? $plain($key), $keys)),
            'ar' => implode('، ', array_map(static fn (string $key): string => $words[$key][1] ?? $plain($key), $keys)),
        ];
    }
}
