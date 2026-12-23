<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;

/**
 * What a published line says about the rule behind it, and what the subjects of the law are called.
 *
 * One place, because a scenario, a comparison of countries and a risk all cite rules, and a citation
 * worded or shaped differently in each could not be followed from one to the other.
 */
final class RuleCitation
{
    /**
     * The source is the *version* of the text rather than the publication: a citation naming only
     * the gazette resolves to whatever it says today.
     *
     * The caller loads `packVersion.pack` and `sourceVersions`.
     *
     * @return array<string, mixed>
     */
    public static function of(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId): array
    {
        $packVersion = $version->packVersion;

        return [
            'jurisdiction_id' => $jurisdictionId,
            'rule_id' => (int) $rule->id,
            'rule_key' => (string) $rule->key,
            'rule_version_id' => (int) $version->id,
            'rule_version_label' => (string) $version->version_label,
            'effective_from' => $version->effective_from?->toDateString(),
            'pack' => $packVersion?->pack?->code,
            'pack_version' => $packVersion?->version_label,
            'source_version_ids' => $version->sourceVersions
                ->map(static fn (LegalSourceVersion $source): int => (int) $source->id)->values()->all(),

            // An active version can never be a model's proposal, so this is false on every line. It
            // is published so that a reader does not have to know that.
            'is_ai_proposed' => $version->isProposal(),
            'title' => (string) $rule->title,
            'title_ar' => (string) $rule->title_ar,
        ];
    }

    /**
     * The texts a version rests on, each by the version of it that was read.
     *
     * The caller loads `sourceVersions.source`.
     *
     * @return list<array<string, mixed>>
     */
    public static function texts(LegalRuleVersion $version): array
    {
        return $version->sourceVersions
            // Where in the text to look, as whoever wrote the rule noted it. The text's own section is wider.
            ->map(static fn (LegalSourceVersion $source): array => self::text($source, $source->pivot?->article_note))
            ->values()->all();
    }

    /**
     * One text, by the version of it that was read.
     *
     * The caller loads `source`.
     *
     * @return array<string, mixed>
     */
    public static function text(LegalSourceVersion $source, ?string $article = null): array
    {
        return [
            'source_version_id' => (int) $source->id,
            'name' => (string) $source->source?->name,
            'name_ar' => (string) ($source->source?->name_ar ?: $source->source?->name),
            'version' => (string) $source->version_label,
            'document' => $source->document_identifier,
            'article' => $article ?? $source->article_section,
            'published_on' => $source->published_on?->toDateString(),
            'read_on' => $source->retrieved_at?->toDateString(),
            'to' => RecordPage::PAGES[LegalSource::class].$source->legal_source_id,
        ];
    }

    /**
     * What each subject a pack may cover is called.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function topics(): array
    {
        return [
            'corporate_tax' => ['en' => 'Tax on profits', 'ar' => 'ضريبة الأرباح'],
            'value_added_tax' => ['en' => 'Tax on sales', 'ar' => 'ضريبة المبيعات'],
            'sales_tax' => ['en' => 'Sales tax by place', 'ar' => 'ضريبة البيع حسب المكان'],
            'withholding_tax' => ['en' => 'Withholding on payments', 'ar' => 'الاستقطاع من المدفوعات'],
            'payroll_and_social' => ['en' => 'Payroll and social contributions', 'ar' => 'الرواتب والاشتراكات الاجتماعية'],
            'customs_and_trade' => ['en' => 'Customs and trade', 'ar' => 'الجمارك والتجارة'],
            'company_formation' => ['en' => 'Forming a company', 'ar' => 'تأسيس الشركات'],
            'licensing' => ['en' => 'Licensing', 'ar' => 'الترخيص'],
            'accounting_and_audit' => ['en' => 'Accounts and audit', 'ar' => 'المحاسبة والتدقيق'],
            'governance_and_filings' => ['en' => 'Governance and filings', 'ar' => 'الحوكمة والإقرارات'],
            'employment' => ['en' => 'Employing people', 'ar' => 'توظيف الأشخاص'],
            'sector_specific' => ['en' => 'Rules for a particular trade', 'ar' => 'قواعد خاصة بنشاط بعينه'],
            'data_and_privacy' => ['en' => 'Data and privacy', 'ar' => 'البيانات والخصوصية'],
            'penalties' => ['en' => 'Penalties', 'ar' => 'الغرامات'],
        ];
    }

    /**
     * What each tax is called.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function taxes(): array
    {
        return [
            TaxType::VAT => ['en' => 'Tax on sales', 'ar' => 'ضريبة المبيعات'],
            TaxType::SALES => ['en' => 'Sales tax by place', 'ar' => 'ضريبة البيع حسب المكان'],
            TaxType::GST => ['en' => 'Goods and services tax', 'ar' => 'ضريبة السلع والخدمات'],
            TaxType::DIGITAL_SERVICES => ['en' => 'Tax on digital services', 'ar' => 'ضريبة الخدمات الرقمية'],
            TaxType::CORPORATE_INCOME => ['en' => 'Tax on profits', 'ar' => 'ضريبة الأرباح'],
            TaxType::WITHHOLDING => ['en' => 'Withholding on payments', 'ar' => 'الاستقطاع من المدفوعات'],
            TaxType::PAYROLL => ['en' => 'Payroll and social contributions', 'ar' => 'الرواتب والاشتراكات الاجتماعية'],
            TaxType::CUSTOMS => ['en' => 'Customs duty', 'ar' => 'الرسوم الجمركية'],
            TaxType::UNKNOWN => ['en' => 'Tax not named by the rule', 'ar' => 'ضريبة لا تسمّيها القاعدة'],
        ];
    }
}
