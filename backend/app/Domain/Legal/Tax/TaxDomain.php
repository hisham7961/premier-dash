<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * Every matter the tax centre answers for, and what each one waits for before it can.
 *
 * A vocabulary, and a complete one: a matter left off the list looks exactly like a matter with
 * nothing wrong in it. Each says whether it is settled by an approved rule, by a source of facts or
 * by a person, because "nothing here yet" sends somebody to three different places.
 */
final class TaxDomain
{
    public const CORPORATE_INCOME = TaxType::CORPORATE_INCOME;

    public const FEDERAL = 'federal';

    public const STATE = 'state';

    public const SALES = TaxType::SALES;

    public const VAT = TaxType::VAT;

    public const GST = TaxType::GST;

    public const WITHHOLDING = TaxType::WITHHOLDING;

    public const DIGITAL_SERVICES = TaxType::DIGITAL_SERVICES;

    public const CUSTOMS = TaxType::CUSTOMS;

    public const PAYROLL = TaxType::PAYROLL;

    public const RESIDENCY = 'residency';

    public const TREATIES = 'treaties';

    public const ECONOMIC_NEXUS = 'economic_nexus';

    public const PERMANENT_ESTABLISHMENT = 'permanent_establishment';

    public const EXEMPTIONS = 'exemptions';

    public const CREDITS = 'credits';

    public const LOSSES = 'losses';

    public const PROVISIONS = 'provisions';

    public const REGISTRATION_MONITORING = 'registration_monitoring';

    public const OPTIMIZATION = 'optimization';

    public const FILING = 'filing';

    public const PAYMENTS = 'payments';

    public const REFUNDS = 'refunds';

    public const PENALTIES = 'penalties';

    /** What a matter waits for. */
    public const A_RULE = 'rule';

    public const A_SOURCE = 'source';

    public const A_PERSON = 'person';

    /** What kind of matter it is, which is how a screen groups them. */
    public const TAXES = 'taxes';

    public const LEVELS = 'levels';

    public const STANDING = 'standing';

    public const RELIEFS = 'reliefs';

    public const AFTERWARDS = 'afterwards';

    /** @var list<string> */
    public const GROUPS = [self::TAXES, self::LEVELS, self::STANDING, self::RELIEFS, self::AFTERWARDS];

    /** domain => [English, Arabic, group, what it waits for] */
    private const CATALOGUE = [
        self::CORPORATE_INCOME => ['Corporate income tax', 'ضريبة دخل الشركات', self::TAXES, self::A_RULE],
        self::SALES => ['Sales tax', 'ضريبة المبيعات', self::TAXES, self::A_RULE],
        self::VAT => ['Value added tax', 'ضريبة القيمة المضافة', self::TAXES, self::A_RULE],
        self::GST => ['Goods and services tax', 'ضريبة السلع والخدمات', self::TAXES, self::A_RULE],
        self::WITHHOLDING => ['Withholding tax', 'ضريبة الاستقطاع', self::TAXES, self::A_RULE],
        self::DIGITAL_SERVICES => ['Digital services tax', 'ضريبة الخدمات الرقمية', self::TAXES, self::A_RULE],
        self::CUSTOMS => ['Customs duties', 'الرسوم الجمركية', self::TAXES, self::A_SOURCE],
        self::PAYROLL => ['Payroll taxes', 'ضرائب الرواتب', self::TAXES, self::A_SOURCE],

        self::FEDERAL => ['Federal tax', 'الضرائب الاتحادية', self::LEVELS, self::A_RULE],
        self::STATE => ['State tax', 'ضرائب الولايات والأقاليم', self::LEVELS, self::A_RULE],

        self::RESIDENCY => ['Tax residency', 'الإقامة الضريبية', self::STANDING, self::A_PERSON],
        self::TREATIES => ['Tax treaties', 'المعاهدات الضريبية', self::STANDING, self::A_PERSON],
        self::ECONOMIC_NEXUS => ['Economic nexus', 'الارتباط الاقتصادي', self::STANDING, self::A_PERSON],
        self::PERMANENT_ESTABLISHMENT => ['Permanent establishment', 'المنشأة الدائمة', self::STANDING, self::A_PERSON],
        self::REGISTRATION_MONITORING => ['Registration thresholds', 'حدود التسجيل الضريبي', self::STANDING, self::A_RULE],

        self::EXEMPTIONS => ['Tax exemptions', 'الإعفاءات الضريبية', self::RELIEFS, self::A_RULE],
        self::CREDITS => ['Tax credits', 'الائتمانات الضريبية', self::RELIEFS, self::A_PERSON],
        self::LOSSES => ['Tax losses', 'الخسائر الضريبية', self::RELIEFS, self::A_RULE],
        self::OPTIMIZATION => ['Lawful alternatives', 'البدائل النظامية', self::RELIEFS, self::A_PERSON],

        self::PROVISIONS => ['Tax provisions', 'مخصصات الضرائب', self::AFTERWARDS, self::A_PERSON],
        self::FILING => ['Tax filing', 'الإقرارات الضريبية', self::AFTERWARDS, self::A_RULE],
        self::PAYMENTS => ['Tax payments', 'المدفوعات الضريبية', self::AFTERWARDS, self::A_PERSON],
        self::REFUNDS => ['Tax refunds', 'استرداد الضرائب', self::AFTERWARDS, self::A_PERSON],
        self::PENALTIES => ['Tax penalties', 'الغرامات الضريبية', self::AFTERWARDS, self::A_RULE],
    ];

    /** @var list<string> */
    public const ALL = [
        self::CORPORATE_INCOME, self::FEDERAL, self::STATE, self::SALES, self::VAT, self::GST, self::WITHHOLDING,
        self::DIGITAL_SERVICES, self::CUSTOMS, self::PAYROLL, self::RESIDENCY, self::TREATIES, self::ECONOMIC_NEXUS,
        self::PERMANENT_ESTABLISHMENT, self::EXEMPTIONS, self::CREDITS, self::LOSSES, self::PROVISIONS,
        self::REGISTRATION_MONITORING, self::OPTIMIZATION, self::FILING, self::PAYMENTS, self::REFUNDS, self::PENALTIES,
    ];

    /** The matters an authority gives a registration number for. */
    public const REGISTRABLE = [
        self::VAT, self::GST, self::SALES, self::CORPORATE_INCOME, self::WITHHOLDING,
        self::PAYROLL, self::CUSTOMS, self::DIGITAL_SERVICES,
    ];

    /** The taxes themselves, which are what can be owed, paid and given back. */
    public const CHARGED = self::REGISTRABLE;

    /** What the register of registrations calls each. A licence or a chamber membership is no tax. */
    private const KINDS = [
        'vat' => self::VAT,
        'gst' => self::GST,
        'sales_tax' => self::SALES,
        'corporate_tax' => self::CORPORATE_INCOME,
        'corporate_income' => self::CORPORATE_INCOME,
        'income_tax' => self::CORPORATE_INCOME,
        'withholding' => self::WITHHOLDING,
        'payroll' => self::PAYROLL,
        'customs' => self::CUSTOMS,
        'digital_services' => self::DIGITAL_SERVICES,
    ];

    private const LEVEL_OF = [
        'federal' => self::FEDERAL,
        'state' => self::STATE,
        'province' => self::STATE,
        'emirate' => self::STATE,
        'governorate' => self::STATE,
        'region' => self::STATE,
    ];

    /** Which question of the register of determinations each of these is. */
    public const QUESTION_OF = [
        self::RESIDENCY => CrossBorderVocabulary::RESIDENCE,
        self::TREATIES => CrossBorderVocabulary::TREATY_ENTITLEMENT,
        self::ECONOMIC_NEXUS => CrossBorderVocabulary::ECONOMIC_NEXUS,
        self::PERMANENT_ESTABLISHMENT => CrossBorderVocabulary::PERMANENT_ESTABLISHMENT,
    ];

    public static function valid(string $domain): bool
    {
        return isset(self::CATALOGUE[$domain]);
    }

    public static function label(string $domain): string
    {
        return self::CATALOGUE[$domain][0] ?? $domain;
    }

    public static function labelAr(string $domain): string
    {
        return self::CATALOGUE[$domain][1] ?? $domain;
    }

    public static function group(string $domain): string
    {
        return self::CATALOGUE[$domain][2];
    }

    public static function waitsFor(string $domain): string
    {
        return self::CATALOGUE[$domain][3];
    }

    /** The tax a registration of this kind is for, or null where it is for none. */
    public static function ofRegistration(string $kind): ?string
    {
        return self::KINDS[$kind] ?? null;
    }

    /** @return list<string> the kinds of registration that are for a tax, the one it usually goes by first */
    public static function kindsFor(string $tax): array
    {
        return array_keys(self::KINDS, $tax, true);
    }

    public static function atLevel(?string $level): ?string
    {
        return self::LEVEL_OF[$level] ?? null;
    }

    /**
     * What an approved rule speaks about. A rate in a federal jurisdiction is two of them: the tax it
     * is a rate of, and the level that charges it.
     *
     * @return list<string>
     */
    public static function ofRule(LegalRule $rule, LegalRuleVersion $version, ?Jurisdiction $where): array
    {
        $outcome = (array) $version->outcome;
        $tax = TaxType::of($outcome, (string) $rule->key);
        $question = array_search($outcome['question'] ?? null, self::QUESTION_OF, true);

        return array_values(array_filter(match ((string) $rule->kind) {
            RuleOutcome::RATE => [self::valid($tax) ? $tax : null, self::atLevel($where?->level)],
            RuleOutcome::EXEMPTION => [self::EXEMPTIONS],
            RuleOutcome::REGISTRATION_THRESHOLD => [self::REGISTRATION_MONITORING],
            RuleOutcome::LOSS_RELIEF => [self::LOSSES],
            RuleOutcome::DOUBLE_TAX_RELIEF => [($outcome['relief_method'] ?? null) === DoubleTaxRelief::CREDIT ? self::CREDITS : self::EXEMPTIONS],
            RuleOutcome::FILING_REQUIREMENT => [self::FILING],
            RuleOutcome::PENALTY => [self::PENALTIES],
            RuleOutcome::CROSS_BORDER_TREATMENT => [$question === false ? null : $question],
            default => [],
        }));
    }
}
