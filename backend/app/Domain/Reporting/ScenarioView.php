<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\ValueType;
use App\Domain\Intelligence\WhatIf\ScenarioComparison;
use App\Domain\Support\Figures;
use Generator;

/**
 * V3 §36's *"exporting"*: a comparison of suppositions as a file.
 *
 * Three things are deliberate about the shape, and the first two are borrowed from
 * {@see ReorderView}, which learnt them the hard way.
 *
 * **Measured and simulated sit in separate columns, always both.** A file carrying only the
 * simulated figure is a number with no argument behind it, and the reader of a spreadsheet three
 * weeks from now has no screen to go back to. Every figure appears twice, as it was and as it was
 * supposed to be, with the change beside them.
 *
 * **The refusals are in it.** A figure this reader was not permitted, or that the ledger could not
 * produce, leaves its cells empty and its reason in the notes column. Dropping those would turn "the
 * profit could not be read" into a file that looks complete, which is the one failure mode a
 * financial comparison cannot have.
 *
 * **The file says what it is, in its own notes and its own title.** A spreadsheet headed "Net
 * profit" and read by somebody who was not there will otherwise be taken for an accounting figure.
 * It is not one: §36 forbids presenting a simulated number beside an actual one without clear
 * labelling, and a file travels further from its label than a screen ever does.
 */
final class ScenarioView
{
    public const TITLE = ['en' => 'Simulated scenario comparison', 'ar' => 'مقارنة سيناريوهات المحاكاة'];

    /**
     * The columns, in the order somebody reads a comparison: which supposition, over what, then the
     * chain from revenue down to profit, then what it would take to break even.
     *
     * @var list<array{key: string, type: string, en: string, ar: string}>
     */
    private const COLUMNS = [
        ['key' => 'scenario', 'type' => 'text', 'en' => 'Scenario', 'ar' => 'السيناريو'],
        ['key' => 'author', 'type' => 'text', 'en' => 'Saved by', 'ar' => 'حفظه'],
        ['key' => 'period', 'type' => 'text', 'en' => 'Period', 'ar' => 'المدة'],
        ['key' => 'currency', 'type' => 'text', 'en' => 'Currency', 'ar' => 'العملة'],
        ['key' => 'assumptions', 'type' => 'text', 'en' => 'Assumptions', 'ar' => 'الافتراضات'],

        ['key' => 'revenue_measured', 'type' => ValueType::MONEY, 'en' => 'Revenue, measured', 'ar' => 'الإيراد المقاس'],
        ['key' => 'revenue_simulated', 'type' => ValueType::MONEY, 'en' => 'Revenue, simulated', 'ar' => 'الإيراد المحاكى'],
        ['key' => 'revenue_change', 'type' => ValueType::MONEY, 'en' => 'Revenue change', 'ar' => 'تغيّر الإيراد'],

        ['key' => 'cost_measured', 'type' => ValueType::MONEY, 'en' => 'Cost of sales, measured', 'ar' => 'تكلفة المبيعات المقاسة'],
        ['key' => 'cost_simulated', 'type' => ValueType::MONEY, 'en' => 'Cost of sales, simulated', 'ar' => 'تكلفة المبيعات المحاكاة'],
        ['key' => 'cost_change', 'type' => ValueType::MONEY, 'en' => 'Cost of sales change', 'ar' => 'تغيّر تكلفة المبيعات'],

        ['key' => 'gross_measured', 'type' => ValueType::MONEY, 'en' => 'Gross profit, measured', 'ar' => 'مجمل الربح المقاس'],
        ['key' => 'gross_simulated', 'type' => ValueType::MONEY, 'en' => 'Gross profit, simulated', 'ar' => 'مجمل الربح المحاكى'],
        ['key' => 'gross_change', 'type' => ValueType::MONEY, 'en' => 'Gross profit change', 'ar' => 'تغيّر مجمل الربح'],

        ['key' => 'margin_measured', 'type' => ValueType::PERCENT, 'en' => 'Gross margin, measured', 'ar' => 'هامش الربح المقاس'],
        ['key' => 'margin_simulated', 'type' => ValueType::PERCENT, 'en' => 'Gross margin, simulated', 'ar' => 'هامش الربح المحاكى'],
        ['key' => 'margin_change_points', 'type' => ValueType::DECIMAL, 'en' => 'Margin change, percentage points', 'ar' => 'تغيّر الهامش بالنقاط المئوية'],

        ['key' => 'expenses_measured', 'type' => ValueType::MONEY, 'en' => 'Operating expenses, measured', 'ar' => 'المصروفات التشغيلية المقاسة'],
        ['key' => 'expenses_simulated', 'type' => ValueType::MONEY, 'en' => 'Operating expenses, simulated', 'ar' => 'المصروفات التشغيلية المحاكاة'],
        ['key' => 'expenses_change', 'type' => ValueType::MONEY, 'en' => 'Operating expenses change', 'ar' => 'تغيّر المصروفات التشغيلية'],

        ['key' => 'net_measured', 'type' => ValueType::MONEY, 'en' => 'Net profit, measured', 'ar' => 'صافي الربح المقاس'],
        ['key' => 'net_simulated', 'type' => ValueType::MONEY, 'en' => 'Net profit, simulated', 'ar' => 'صافي الربح المحاكى'],
        ['key' => 'net_change', 'type' => ValueType::MONEY, 'en' => 'Net profit change', 'ar' => 'تغيّر صافي الربح'],

        ['key' => 'break_even_revenue', 'type' => ValueType::MONEY, 'en' => 'Break-even revenue, simulated', 'ar' => 'إيراد التعادل المحاكى'],
        ['key' => 'break_even_distance', 'type' => ValueType::MONEY, 'en' => 'Above break-even', 'ar' => 'فوق التعادل'],
        ['key' => 'cash_change', 'type' => ValueType::MONEY, 'en' => 'Eventual cash change, undated', 'ar' => 'تغيّر النقد النهائي بلا تاريخ'],

        ['key' => 'notes', 'type' => 'text', 'en' => 'What could not be read', 'ar' => 'ما تعذّرت قراءته'],
    ];

    /**
     * @param  array<string, mixed>  $comparison  as {@see ScenarioComparison} returns it
     * @return array{
     *     title: string,
     *     columns: list<string>,
     *     types: list<string>,
     *     headers: list<string>,
     *     rows: Generator,
     *     notes: list<string>
     * }
     */
    public function build(array $comparison, string $locale): array
    {
        $arabic = $locale === 'ar';

        return [
            'title' => self::TITLE[$arabic ? 'ar' : 'en'],
            'columns' => array_map(static fn (array $c): string => $c['key'], self::COLUMNS),
            'types' => array_map(static fn (array $c): string => $c['type'], self::COLUMNS),
            'headers' => array_map(static fn (array $c): string => $arabic ? $c['ar'] : $c['en'], self::COLUMNS),
            'rows' => self::rows($comparison, $arabic),
            'notes' => self::notes($comparison, $arabic),
        ];
    }

    /**
     * @param  array<string, mixed>  $comparison
     * @return Generator<int, list<string|null>>
     */
    private static function rows(array $comparison, bool $arabic): Generator
    {
        /** @var array<string, array<string, mixed>> $baselines */
        $baselines = $comparison['baselines'] ?? [];

        /** @var array<int, array<string, mixed>> $scenarios */
        $scenarios = $comparison['scenarios'] ?? [];

        foreach ($scenarios as $column) {
            /** @var array<string, Metric> $baseline */
            $baseline = $baselines[$column['baseline_key']]['figures'] ?? [];
            /** @var array<string, Metric> $simulated */
            $simulated = $column['scenario'] ?? [];
            /** @var array<string, array<string, Metric>> $impact */
            $impact = $column['impact'] ?? [];

            $cells = [
                'scenario' => $column['name'],
                'author' => $column['author'],
                'period' => $column['period'],
                'currency' => $column['currency'],
                'assumptions' => self::assumptions($column, $arabic),

                'revenue_measured' => self::decimal($baseline['revenue'] ?? null),
                'revenue_simulated' => self::decimal($simulated['revenue'] ?? null),
                'revenue_change' => self::decimal($impact['revenue']['change'] ?? null),

                'cost_measured' => self::decimal($baseline['cost_of_sales'] ?? null),
                'cost_simulated' => self::decimal($simulated['cost_of_sales'] ?? null),
                'cost_change' => self::decimal($impact['cost_of_sales']['change'] ?? null),

                'gross_measured' => self::decimal($baseline['gross_profit'] ?? null),
                'gross_simulated' => self::decimal($simulated['gross_profit'] ?? null),
                'gross_change' => self::decimal($impact['gross_profit']['change'] ?? null),

                'margin_measured' => self::decimal($baseline['gross_margin_percent'] ?? null),
                'margin_simulated' => self::decimal($simulated['gross_margin_percent'] ?? null),
                'margin_change_points' => self::decimal($impact['gross_margin_percent']['change'] ?? null),

                'expenses_measured' => self::decimal($baseline['operating_expenses'] ?? null),
                'expenses_simulated' => self::decimal($simulated['operating_expenses'] ?? null),
                'expenses_change' => self::decimal($impact['operating_expenses']['change'] ?? null),

                'net_measured' => self::decimal($baseline['net_profit'] ?? null),
                'net_simulated' => self::decimal($simulated['net_profit'] ?? null),
                'net_change' => self::decimal($impact['net_profit']['change'] ?? null),

                'break_even_revenue' => self::decimal($column['break_even']['revenue'] ?? null),
                'break_even_distance' => self::decimal($column['break_even']['distance'] ?? null),
                'cash_change' => self::decimal($column['cash_flow_impact']['eventual_cash_change'] ?? null),

                'notes' => self::whatIsMissing($column, $baseline, $simulated, $arabic),
            ];

            yield array_map(
                static fn (array $c) => $cells[$c['key']] ?? null,
                self::COLUMNS,
            );
        }
    }

    /** A figure's value, or nothing at all where it was withheld. Never a stand-in zero. */
    private static function decimal(mixed $metric): ?string
    {
        return $metric instanceof Metric && $metric->isAvailable() ? $metric->decimal() : null;
    }

    /** @param array<string, mixed> $column */
    private static function assumptions(array $column, bool $arabic): string
    {
        /** @var array<int, mixed> $assumptions */
        $assumptions = $column['assumptions'] ?? [];
        $parts = [];

        foreach ($assumptions as $assumption) {
            $payload = $assumption instanceof \JsonSerializable ? $assumption->jsonSerialize() : (array) $assumption;
            $label = $arabic ? ($payload['label_ar'] ?? '') : ($payload['label'] ?? '');
            $change = (string) ($payload['change_percent'] ?? '0');
            $parts[] = $label.' '.(str_starts_with($change, '-') ? $change : '+'.$change).'%';
        }

        return implode(', ', $parts);
    }

    /**
     * Every figure that is not in this row, and why. An empty cell with no reason is a gap a
     * reader fills in themselves, usually with a nought.
     *
     * @param  array<string, mixed>  $column
     * @param  array<string, Metric>  $baseline
     * @param  array<string, Metric>  $simulated
     */
    private static function whatIsMissing(array $column, array $baseline, array $simulated, bool $arabic): string
    {
        if (($column['runnable'] ?? true) === false) {
            /** @var array<int, array{code: string, en: string, ar: string}> $problems */
            $problems = $column['problems'] ?? [];

            return implode(' ', array_map(
                static fn (array $problem): string => $arabic ? $problem['ar'] : $problem['en'],
                $problems,
            ));
        }

        $labels = [
            'revenue' => ['Revenue', 'الإيراد'],
            'cost_of_sales' => ['Cost of sales', 'تكلفة المبيعات'],
            'gross_profit' => ['Gross profit', 'مجمل الربح'],
            'gross_margin_percent' => ['Gross margin', 'هامش الربح'],
            'operating_expenses' => ['Operating expenses', 'المصروفات التشغيلية'],
            'net_profit' => ['Net profit', 'صافي الربح'],
        ];
        // Money the chain takes off the result that none of its columns shows.
        $untold = ($baseline[ExpenseBasis::AMOUNT] ?? null)?->money();

        $missing = [];

        foreach ($labels as $key => [$en, $ar]) {
            $metric = $simulated[$key] ?? $baseline[$key] ?? null;

            if ($metric instanceof Metric && ! $metric->isAvailable()) {
                $missing[] = ($arabic ? $ar : $en).': '.$metric->explained()[$arabic ? 'ar' : 'en'];
            }
        }

        if ($untold !== null) {
            $amount = Figures::money($untold->amount, $untold->currency);
            $missing[] = $arabic
                ? 'وطُرح من صافي الربح كذلك '.Figures::inline((string) $amount).' من مصروفات غير معروفة الصنف.'
                : 'Expenses of a kind not known, '.$amount.' in all, are taken off the net profit as well.';
        }

        return implode(' ', $missing);
    }

    /**
     * @param  array<string, mixed>  $comparison
     * @return list<string>
     */
    private static function notes(array $comparison, bool $arabic): array
    {
        $notes = [$arabic
            ? 'كل عمود محاكاة في هذا الملف مفترَض لا مسجَّل. الأعمدة المقاسة وحدها أرقام محاسبية، ولم يُكتب شيء من هذا إلى أودو ولم يتغيّر أي سجل تاريخي.'
            : 'Every simulated column in this file is supposed, not recorded. Only the measured columns are accounting figures. Nothing here was written to Odoo and no historical record has changed.'];

        /** @var array<int, array<string, mixed>> $warnings */
        $warnings = $comparison['warnings'] ?? [];

        foreach ($warnings as $warning) {
            if (($warning['code'] ?? '') === 'these_figures_are_simulated') {
                continue;
            }

            $notes[] = (string) ($arabic ? ($warning['message_ar'] ?? '') : ($warning['message'] ?? ''));
        }

        if (($comparison['comparable'] ?? true) === false) {
            $notes[] = $arabic
                ? 'هذه الأعمدة ليست مقارنة متكافئة: لا تطرح واحداً من آخر.'
                : 'These columns are not a like-for-like comparison: do not subtract one from another.';
        }

        return array_values(array_filter($notes, static fn (string $note): bool => $note !== ''));
    }
}
