<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Legal\LegalFactKey;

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
     * What a rule could not read, by the name of the fact behind each input.
     *
     * An input that is not a fact, such as how a service is classed, is named by its own words.
     *
     * @param  array<string, mixed>  $declared  The rule version's own inputs.
     * @param  array<string, string>|list<string>  $gaps
     * @return array{en: string, ar: string}
     */
    public static function missing(array $declared, array $gaps): array
    {
        $names = array_is_list($gaps) ? $gaps : array_keys($gaps);
        $keys = [];

        foreach ($names as $name) {
            $input = $declared[$name] ?? null;
            $keys[] = is_array($input) && is_string($input['fact_key'] ?? null) ? $input['fact_key'] : (string) $name;
        }

        return self::facts(array_values(array_unique($keys)));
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
