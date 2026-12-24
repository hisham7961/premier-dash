<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Research\Search\Words;

/**
 * Which subject of the law a title or an address speaks of, by the words people use for it in both languages.
 *
 * It only sorts what is found, so that a person looking for one subject sees that one first. It says nothing of
 * what a text means, and no rule is drafted from it.
 */
final class SubjectWords
{
    private const OF = [
        'value_added_tax' => ['value added tax', 'vat', 'gst', 'goods services tax', 'القيمة المضافة'],
        'sales_tax' => ['sales tax', 'ضريبة المبيعات', 'ضريبة البيع'],
        'withholding_tax' => ['withholding tax', 'withholding', 'ضريبة الاستقطاع', 'الخصم من المنبع'],
        'corporate_tax' => ['corporate tax', 'corporation tax', 'income tax', 'profits tax', 'ضريبة الشركات', 'ضريبة الدخل', 'ضريبة الأرباح'],
        'payroll_and_social' => ['social security', 'social insurance', 'payroll', 'pension', 'التأمينات الاجتماعية', 'التأمين الاجتماعي', 'الضمان الاجتماعي'],
        'customs_and_trade' => ['customs', 'tariff', 'import', 'export', 'الجمارك', 'التعرفة', 'الاستيراد', 'التصدير'],
        'company_formation' => ['companies law', 'companies act', 'company registration', 'commercial register', 'قانون الشركات', 'نظام الشركات', 'السجل التجاري'],
        'licensing' => ['licence', 'license', 'licensing', 'permit', 'الترخيص', 'التراخيص', 'رخصة'],
        'accounting_and_audit' => ['accounting', 'audit', 'financial statements', 'المحاسبة', 'التدقيق', 'مراجعة الحسابات'],
        'governance_and_filings' => ['governance', 'beneficial owner', 'economic substance', 'annual return', 'الحوكمة', 'المستفيد الحقيقي', 'الإقرار السنوي'],
        'employment' => ['labour law', 'labor law', 'employment', 'wages', 'قانون العمل', 'نظام العمل', 'الأجور'],
        'data_and_privacy' => ['data protection', 'privacy', 'personal data', 'حماية البيانات', 'الخصوصية', 'البيانات الشخصية'],
        'penalties' => ['penalties', 'penalty', 'fines', 'sanctions', 'الغرامات', 'العقوبات', 'الجزاءات'],
        'sector_specific' => ['food safety', 'consumer protection', 'telecommunications', 'health regulation', 'سلامة الغذاء', 'حماية المستهلك', 'الاتصالات'],
    ];

    /** Words that say a page is a legal text, whatever it is about. */
    private const A_TEXT = ['law', 'act', 'decree', 'regulation', 'regulations', 'resolution', 'circular', 'gazette', 'legislation',
        'قانون', 'نظام', 'مرسوم', 'لائحة', 'قرار', 'تعميم', 'الجريدة الرسمية', 'تشريع', 'التشريعات'];

    /** The subject the words speak of, or null where they name none. */
    public static function topicOf(?string ...$said): ?string
    {
        foreach (self::OF as $topic => $_) {
            if (self::speaksOf($topic, ...$said)) {
                return $topic;
            }
        }

        return null;
    }

    public static function speaksOf(string $topic, ?string ...$said): bool
    {
        return array_any(self::OF[$topic] ?? [], static fn (string $phrase): bool => Words::of($phrase)->in(...$said) > 0.0);
    }

    public static function namesAText(?string ...$said): bool
    {
        return array_any(self::A_TEXT, static fn (string $word): bool => Words::of($word)->in(...$said) > 0.0);
    }

    /** What to search for, in words a public body uses in its titles. */
    public static function toSearch(string $topic): string
    {
        return self::OF[$topic][0] ?? str_replace('_', ' ', $topic);
    }
}
