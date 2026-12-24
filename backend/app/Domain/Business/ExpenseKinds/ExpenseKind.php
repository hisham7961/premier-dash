<?php

declare(strict_types=1);

namespace App\Domain\Business\ExpenseKinds;

/** The kinds of expense Odoo tells apart, by its own names for them. No other kind can be said here. */
final class ExpenseKind
{
    /** What is said when an approved kind was wrong and nobody knows the right one. No posting carries it. */
    public const NOT_KNOWN = 'not_known';

    /** @var array<string, array{en: string, ar: string, means_en: string, means_ar: string}> */
    private const KINDS = [
        'expense' => [
            'en' => 'Operating expense', 'ar' => 'مصروف تشغيلي',
            'means_en' => 'What it costs to run the company: rent, salaries, services.',
            'means_ar' => 'ما يكلفه تشغيل الشركة: الإيجار والرواتب والخدمات.',
        ],
        'expense_other' => [
            'en' => 'Other expense', 'ar' => 'مصروف آخر',
            'means_en' => 'An expense beside the ordinary business. It is counted among the operating expenses here.',
            'means_ar' => 'مصروف خارج النشاط المعتاد. وهو محسوب هنا ضمن المصروفات التشغيلية.',
        ],
        'expense_depreciation' => [
            'en' => 'Depreciation', 'ar' => 'إهلاك',
            'means_en' => 'The wearing out of what the company owns. No money is paid for it.',
            'means_ar' => 'تناقص قيمة ما تملكه الشركة. ولا تُدفع عنه نقود.',
        ],
        'expense_direct_cost' => [
            'en' => 'Cost of sales', 'ar' => 'تكلفة المبيعات',
            'means_en' => 'What the goods or services that were sold cost. It is taken off the gross profit.',
            'means_ar' => 'ما كلّفته البضاعة أو الخدمات المبيعة. وهي تُطرح من إجمالي الربح.',
        ],
        self::NOT_KNOWN => [
            'en' => 'Not known', 'ar' => 'غير معروف',
            'means_en' => 'Takes back the kind that was approved for these days. The expense stands as one of unknown kind again.',
            'means_ar' => 'يُلغي النوع الذي اعتُمد لهذه الأيام، فيعود المصروف مصروفاً غير معروف النوع.',
        ],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::KINDS);
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function named(string $kind): array
    {
        return ['code' => $kind, 'en' => self::KINDS[$kind]['en'] ?? $kind, 'ar' => self::KINDS[$kind]['ar'] ?? $kind];
    }

    /** @return list<array{code: string, takes_back: bool, en: string, ar: string, means_en: string, means_ar: string}> */
    public static function catalogue(): array
    {
        return array_map(static fn (string $kind): array => ['code' => $kind, 'takes_back' => $kind === self::NOT_KNOWN, ...self::KINDS[$kind]], self::all());
    }
}
