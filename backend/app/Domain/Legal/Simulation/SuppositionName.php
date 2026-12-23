<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Derived\FigureName;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Legal\Rules\CodedValue;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Tax\SaleAttribute;

/**
 * The names under which a rule may read what a scenario supposes.
 *
 * A rule version declares its own inputs, and one of source `supplied` is answered by whoever asks —
 * a scenario, here. Somebody has to say what the names mean, or a pack that reads `legal_form` and a
 * simulator that supposes `entity_form` pass each other in silence and the owner is told the rule is
 * undecided. These are the names this platform answers without being asked.
 *
 * A rule reading any other name is not an error and is not guessed at: it comes back as an open
 * question with the label its curator gave it, and the author may answer it.
 */
final class SuppositionName
{
    public const ENTITY_FORM = 'entity_form';

    public const ESTABLISHMENT_KIND = 'establishment_kind';

    public const ACTIVITY_CODE = 'activity_code';

    public const ACTIVITY_CODES = 'activity_codes';

    public const HEADCOUNT = 'headcount';

    public const TURNOVER = 'turnover';

    public const TAXABLE_PROFIT = 'taxable_profit';

    public const DESTINATION_COUNTRY = 'destination_country';

    public const SUPPLY_COUNTRY = 'supply_country';

    public const IS_ESTABLISHED_HERE = 'is_established_here';

    public const IS_A_DIGITAL_SERVICE = 'is_a_digital_service';

    public const PRODUCT_KIND = 'product_kind';

    public const CUSTOMER_IS_A_BUSINESS = 'customer_is_a_business';

    public const CUSTOMS_VALUE = 'customs_value';

    public const CLASSIFICATION_CODE = 'classification_code';

    public const ORIGIN_COUNTRY = 'origin_country';

    public const ANNUAL_SALARY = 'annual_salary_per_person';

    public const ANNUAL_PAYROLL = 'annual_payroll';

    public const DISTRIBUTION_AMOUNT = 'distribution_amount';

    public const RECIPIENT_COUNTRY = 'recipient_country';

    public const RECIPIENT_IS_A_BUSINESS = 'recipient_is_a_business';

    public const RECIPIENT_SHARE = 'recipient_share_percent';

    public const HAS_RELATED_PARTY_DEALINGS = 'has_related_party_transactions';

    public const RELATED_PARTY_VALUE = 'related_party_transaction_value';

    public const IS_IN_A_TAX_GROUP = 'is_in_a_tax_group';

    public const HAS_A_HOLDING_COMPANY = 'has_a_holding_company';

    /** What {@see self::ESTABLISHMENT_KIND} may be. */
    public const BRANCH = 'branch';

    public const SUBSIDIARY = 'subsidiary';

    /**
     * Each name with what it is called, for a question whose curator wrote no label.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function labels(): array
    {
        return [
            self::ENTITY_FORM => ['en' => 'Legal form', 'ar' => 'الشكل القانوني'],
            self::ESTABLISHMENT_KIND => ['en' => 'Branch or separate company', 'ar' => 'فرع أم شركة مستقلة'],
            self::ACTIVITY_CODE => ['en' => 'Activity', 'ar' => 'النشاط'],
            self::ACTIVITY_CODES => ['en' => 'Activities', 'ar' => 'الأنشطة'],
            self::HEADCOUNT => ['en' => 'Employees', 'ar' => 'عدد الموظفين'],
            self::TURNOVER => ['en' => 'Turnover', 'ar' => 'الإيراد'],
            self::TAXABLE_PROFIT => ['en' => 'Taxable profit', 'ar' => 'الربح الخاضع للضريبة'],
            self::DESTINATION_COUNTRY => ['en' => 'Destination', 'ar' => 'الوجهة'],
            self::SUPPLY_COUNTRY => ['en' => 'Country it is supplied from', 'ar' => 'الدولة المورَّد منها'],
            self::IS_ESTABLISHED_HERE => ['en' => 'Established in this jurisdiction', 'ar' => 'له منشأة في هذه الولاية القضائية'],
            self::IS_A_DIGITAL_SERVICE => ['en' => 'A digital service', 'ar' => 'خدمة رقمية'],
            self::PRODUCT_KIND => ['en' => 'What is sold', 'ar' => 'ما الذي يُباع'],
            self::CUSTOMER_IS_A_BUSINESS => ['en' => 'The customer is a company', 'ar' => 'العميل شركة'],
            self::CUSTOMS_VALUE => ['en' => 'Customs value', 'ar' => 'القيمة الجمركية'],
            self::CLASSIFICATION_CODE => ['en' => 'Tariff classification', 'ar' => 'التصنيف الجمركي'],
            self::ORIGIN_COUNTRY => ['en' => 'Country of origin', 'ar' => 'بلد المنشأ'],
            self::ANNUAL_SALARY => ['en' => 'Salary per person a year', 'ar' => 'راتب الموظف سنوياً'],
            self::ANNUAL_PAYROLL => ['en' => 'Total salaries a year', 'ar' => 'إجمالي الرواتب سنوياً'],
            self::DISTRIBUTION_AMOUNT => ['en' => 'Amount distributed', 'ar' => 'المبلغ الموزَّع'],
            self::RECIPIENT_COUNTRY => ['en' => 'Country of the shareholder', 'ar' => 'دولة المساهم'],
            self::RECIPIENT_IS_A_BUSINESS => ['en' => 'The shareholder is a company', 'ar' => 'المساهم شركة'],
            self::RECIPIENT_SHARE => ['en' => 'Share held by the shareholder', 'ar' => 'حصة المساهم'],
            self::HAS_RELATED_PARTY_DEALINGS => ['en' => 'Deals with companies in its own group', 'ar' => 'يتعامل مع شركات من مجموعته'],
            self::RELATED_PARTY_VALUE => ['en' => 'Value of dealings inside the group', 'ar' => 'قيمة التعاملات داخل المجموعة'],
            self::IS_IN_A_TAX_GROUP => ['en' => 'Member of a tax group', 'ar' => 'عضو في مجموعة ضريبية'],
            self::HAS_A_HOLDING_COMPANY => ['en' => 'Owned by a holding company', 'ar' => 'تملكه شركة قابضة'],
        ];
    }

    /**
     * What an input may be, where that is a closed list and the words for it are this platform's.
     *
     * @return array<string, array<string, array{en: string, ar: string}>>
     */
    public static function values(): array
    {
        return [
            self::ESTABLISHMENT_KIND => [
                self::BRANCH => ['en' => 'Branch', 'ar' => 'فرع'],
                self::SUBSIDIARY => ['en' => 'Separate company', 'ar' => 'شركة مستقلة'],
            ],
            self::PRODUCT_KIND => [
                'goods' => ['en' => 'Goods', 'ar' => 'سلع'],
                'service' => ['en' => 'A service', 'ar' => 'خدمة'],
            ],
        ];
    }

    /**
     * The answers a question can be given, where its rule or this platform closes the list.
     *
     * @param  array<string, mixed>  $spec
     * @return list<array{value: string, en: string, ar: string}>
     */
    public static function choices(string $name, array $spec): array
    {
        $words = self::values()[$name] ?? [];

        return array_map(
            static fn (string $value): array => ['value' => $value, ...($words[$value] ?? CodedValue::named($value, $spec, $name) ?? ['en' => $value, 'ar' => $value])],
            CodedValue::closedList($spec) ?: array_keys($words),
        );
    }

    /**
     * What a value is called where the value itself is a code: one of a closed list, or a country.
     *
     * @param  array<string, mixed>  $spec
     * @return array{says: string|null, says_ar: string|null}
     */
    public static function says(string $name, array $spec, mixed $value): array
    {
        $words = array_column(self::choices($name, $spec), null, 'value');
        $isACountry = ($spec['type'] ?? null) === RuleInputs::COUNTRY_CODE;
        $says = [];

        foreach (is_array($value) ? $value : [$value] as $one) {
            $word = match (true) {
                ! is_string($one) => null,
                $isACountry => array_combine(['value', 'en', 'ar'], array_values(Places::named(mb_strtoupper($one)))),
                default => $words[$one] ?? null,
            };

            if ($word === null) {
                return ['says' => null, 'says_ar' => null];
            }

            $says[] = $word;
        }

        return $says === [] ? ['says' => null, 'says_ar' => null] : [
            'says' => implode(', ', array_column($says, 'en')),
            'says_ar' => implode('، ', array_column($says, 'ar')),
        ];
    }

    /**
     * Each recorded fact with what it is called, in the words the entity's own page uses.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    private static function facts(): array
    {
        return [
            LegalFactKey::SHAREHOLDER => ['en' => 'Shareholders', 'ar' => 'المساهمون'],
            LegalFactKey::ULTIMATE_BENEFICIAL_OWNER => ['en' => 'Beneficial owners', 'ar' => 'المستفيدون الحقيقيون'],
            LegalFactKey::DIRECTOR => ['en' => 'Directors', 'ar' => 'أعضاء الإدارة'],
            LegalFactKey::BANK_ACCOUNT => ['en' => 'Bank accounts', 'ar' => 'الحسابات البنكية'],
            LegalFactKey::ACCOUNTING_SOURCE => ['en' => 'Accounting source', 'ar' => 'المصدر المحاسبي'],
            LegalFactKey::ASSIGNED_ADVISOR => ['en' => 'Adviser', 'ar' => 'المستشار'],
            LegalFactKey::LICENSED_ACTIVITY => ['en' => 'Licensed activities', 'ar' => 'الأنشطة المرخَّصة'],
            LegalFactKey::ACTUAL_ACTIVITY => ['en' => 'Activities carried on', 'ar' => 'الأنشطة المُمارَسة'],
            LegalFactKey::MARKET => ['en' => 'Markets', 'ar' => 'الأسواق'],
            LegalFactKey::CUSTOMER_COUNTRY => ['en' => 'Customer countries', 'ar' => 'دول العملاء'],
            LegalFactKey::SUPPLIER_COUNTRY => ['en' => 'Supplier countries', 'ar' => 'دول المورّدين'],
            LegalFactKey::EMPLOYEE_COUNT => ['en' => 'Employees', 'ar' => 'عدد الموظفين'],
            LegalFactKey::TAX_CLASSIFICATION => ['en' => 'Tax classification', 'ar' => 'التصنيف الضريبي'],
            LegalFactKey::TAX_RESIDENCY => ['en' => 'Tax residence', 'ar' => 'الإقامة الضريبية'],
            LegalFactKey::FISCAL_PERIOD => ['en' => 'Fiscal year', 'ar' => 'السنة المالية'],
            LegalFactKey::REGISTERED_ADDRESS => ['en' => 'Registered address', 'ar' => 'العنوان المسجَّل'],
            LegalFactKey::LICENCE => ['en' => 'Licences', 'ar' => 'الرخص'],
            LegalFactKey::CERTIFICATE => ['en' => 'Certificates', 'ar' => 'الشهادات'],
            LegalFactKey::RELATED_PARTY => ['en' => 'Related parties', 'ar' => 'الأطراف ذات العلاقة'],
            LegalFactKey::SHARE_CAPITAL => ['en' => 'Share capital', 'ar' => 'رأس المال'],
            LegalFactKey::HAS_NONE => ['en' => 'What it does not have', 'ar' => 'ما ليس لديه'],
        ];
    }

    /**
     * Each property of a sale a rule may read, where it is not already a name above.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    private static function sales(): array
    {
        return [
            SaleAttribute::PRODUCT_CATEGORY => ['en' => 'Product category', 'ar' => 'فئة المنتج'],
            SaleAttribute::PRODUCT_REFERENCE => ['en' => 'Product reference', 'ar' => 'مرجع المنتج'],
            SaleAttribute::CUSTOMER_COUNTRY => ['en' => 'Country of the customer', 'ar' => 'دولة العميل'],
            SaleAttribute::CUSTOMER_HAS_A_TAX_NUMBER => ['en' => 'The customer has a tax number', 'ar' => 'للعميل رقم ضريبي'],
            SaleAttribute::FISCAL_POSITION => ['en' => 'Tax treatment recorded on the invoice', 'ar' => 'المعاملة الضريبية المسجَّلة على الفاتورة'],
        ];
    }

    /**
     * What an input of a rule is called: the curator's own words first, then this platform's.
     *
     * @param  array<string, mixed>  $spec
     * @return array{0: string, 1: string}
     */
    public static function called(string $name, array $spec): array
    {
        $spec = FirstPeriod::declared($name) ?? $spec;
        $own = $spec['label'] ?? null;
        $ownAr = $spec['label_ar'] ?? null;

        if (is_string($own) && trim($own) !== '' && is_string($ownAr) && trim($ownAr) !== '') {
            return [$own, $ownAr];
        }

        $field = (string) ($spec['record_key'] ?? '');

        $known = self::facts()[(string) ($spec['fact_key'] ?? '')]
            // Before the names a question goes by: the recipient of a payment is not a shareholder.
            ?? (RecordAttribute::exists($field) ? RuleWords::say('record.'.$field) : null)
            ?? EntityAttribute::called($spec)
            // A figure of one place, or of one part of what is sold, is not what its name in the rule may say.
            ?? (isset($spec['of']) || isset($spec['country']) || isset($spec['state']) ? FigureName::read($spec) : null)
            ?? self::labels()[$name]
            ?? self::labels()[(string) ($spec['sale_key'] ?? '')]
            ?? self::sales()[(string) ($spec['sale_key'] ?? '')]
            ?? null;

        if ($known !== null) {
            return [$known['en'], $known['ar']];
        }

        $figure = FigureName::read($spec);

        if ($figure !== null) {
            return [$figure['en'], $figure['ar']];
        }

        // The rule's own name for it. Not translated, because a translation this platform made up
        // could ask a different question from the one the rule reads.
        $plain = str_replace('_', ' ', $name);

        return [is_string($own) && trim($own) !== '' ? $own : $plain, is_string($ownAr) && trim($ownAr) !== '' ? $ownAr : $plain];
    }

    /**
     * What each of these inputs of one rule is called.
     *
     * @param  list<string>  $names
     * @param  mixed  $declared  the inputs its version declares
     * @return list<array{0: string, 1: string}>
     */
    public static function each(array $names, mixed $declared): array
    {
        return array_map(
            static fn (string $name): array => self::called($name, is_array($declared[$name] ?? null) ? $declared[$name] : []),
            $names,
        );
    }

    /**
     * Inputs as a sentence lists them, each once.
     *
     * @param  list<array{0: string, 1: string}>  $called
     * @return array{0: string, 1: string}
     */
    public static function listed(array $called): array
    {
        return [
            implode(', ', array_unique(array_column($called, 0))),
            implode('، ', array_unique(array_column($called, 1))),
        ];
    }
}
