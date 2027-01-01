<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Intelligence\ValueType;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Domain\Support\PeriodName;
use Generator;

/**
 * V3 §37's budget against actual, as a file.
 *
 * One row per budgeted period, which is the form an accountant asks for: twelve rows for a year,
 * each saying what was planned, what happened, and the difference. The year's own figures — the
 * total plan, the year to date and the run rate — are repeated on every row of a group rather than
 * added as a thirteenth row of a different kind, because a spreadsheet with two row shapes in one
 * sheet cannot be filtered or pivoted.
 *
 * Three things are deliberate, and all three are the same lessons {@see ScenarioView} and
 * {@see ReorderView} already carry.
 *
 * **Plan and actual sit in separate columns, always both.** A variance alone is a number with no
 * argument behind it.
 *
 * **The refusals are in it.** A figure withheld for permission, or one the ledger could not
 * produce, leaves its cells empty and its reason in the notes column. An empty cell is not a
 * nought: a month before the imported history has no actual, and writing 0 there would read as a
 * month in which nothing was spent and the whole budget was saved.
 *
 * **The file says the plan is not a record.** §37 asks that management budgets be kept separate
 * from authoritative accounting records, and a file travels much further from its label than a
 * screen does. The title says it, and so does the first note.
 */
final class BudgetView
{
    public const TITLE = ['en' => 'Budget against actual', 'ar' => 'الميزانية مقابل الفعلي'];

    /**
     * @var list<array{key: string, type: string, en: string, ar: string}>
     */
    private const COLUMNS = [
        ['key' => 'company', 'type' => 'text', 'en' => 'Company', 'ar' => 'الشركة'],
        ['key' => 'measure', 'type' => 'text', 'en' => 'Figure budgeted', 'ar' => 'الرقم المُوازَن'],
        ['key' => 'scope', 'type' => 'text', 'en' => 'Budgeted by', 'ar' => 'حسب'],
        ['key' => 'member', 'type' => 'text', 'en' => 'Which one', 'ar' => 'أيّها'],
        ['key' => 'period', 'type' => 'text', 'en' => 'Period', 'ar' => 'الفترة'],
        ['key' => 'currency', 'type' => 'text', 'en' => 'Currency', 'ar' => 'العملة'],

        ['key' => 'budget', 'type' => ValueType::MONEY, 'en' => 'Budget (plan)', 'ar' => 'الميزانية (خطة)'],
        ['key' => 'actual', 'type' => ValueType::MONEY, 'en' => 'Actual (records)', 'ar' => 'الفعلي (سجلات)'],
        ['key' => 'variance', 'type' => ValueType::MONEY, 'en' => 'Variance', 'ar' => 'الانحراف'],
        ['key' => 'variance_percent', 'type' => ValueType::PERCENT, 'en' => 'Variance %', 'ar' => 'نسبة الانحراف'],
        ['key' => 'share_percent', 'type' => ValueType::PERCENT, 'en' => 'Achieved or consumed %', 'ar' => 'نسبة التحقق أو الاستهلاك'],
        ['key' => 'remaining', 'type' => ValueType::MONEY, 'en' => 'Remaining', 'ar' => 'المتبقي'],
        ['key' => 'expected_to_date', 'type' => ValueType::MONEY, 'en' => 'Even run-rate to date', 'ar' => 'الوتيرة المتساوية حتى تاريخه'],
        ['key' => 'status', 'type' => 'text', 'en' => 'Standing', 'ar' => 'الحالة'],

        ['key' => 'year_budget', 'type' => ValueType::MONEY, 'en' => 'Year budget (plan)', 'ar' => 'ميزانية العام (خطة)'],
        ['key' => 'year_actual', 'type' => ValueType::MONEY, 'en' => 'Year to date (records)', 'ar' => 'العام حتى تاريخه (سجلات)'],
        ['key' => 'year_forecast', 'type' => ValueType::MONEY, 'en' => 'Year-end at this run rate (estimate)', 'ar' => 'نهاية العام بهذه الوتيرة (تقدير)'],
        ['key' => 'year_forecast_variance', 'type' => ValueType::MONEY, 'en' => 'Year-end against plan (estimate)', 'ar' => 'نهاية العام مقابل الخطة (تقدير)'],

        ['key' => 'notes', 'type' => 'text', 'en' => 'What could not be read', 'ar' => 'ما تعذّرت قراءته'],
        ['key' => 'estimate', 'type' => 'text', 'en' => 'Why the actual is an estimate', 'ar' => 'لماذا الفعلي تقدير'],
    ];

    /**
     * @param  array{groups: list<array<string, mixed>>, warnings: list<array<string, string>>}  $answer
     * @return array{
     *     title: string,
     *     columns: list<string>,
     *     types: list<string>,
     *     headers: list<string>,
     *     rows: Generator,
     *     notes: list<string>,
     *     words: array<string, array<string, string>>
     * }
     */
    public function build(array $answer, MetricContext $context, string $locale): array
    {
        $arabic = $locale === 'ar';

        return [
            'title' => self::TITLE[$arabic ? 'ar' : 'en'],
            'columns' => array_map(static fn (array $c): string => $c['key'], self::COLUMNS),
            'types' => array_map(static fn (array $c): string => $c['type'], self::COLUMNS),
            'headers' => array_map(static fn (array $c): string => $arabic ? $c['ar'] : $c['en'], self::COLUMNS),
            'rows' => self::rows($answer, $context, $arabic),
            'notes' => self::notes($answer, $context, $arabic),
            // The codes of two columns as a reader says them. Paper takes them; the other files keep the codes.
            'words' => [
                'status' => array_map(static fn (array $word): string => $word[$arabic ? 'ar' : 'en'], StatusLabels::sets()[StatusLabels::BUDGET_STATUS]),
                'scope' => array_column(BudgetScope::catalogue(), $arabic ? 'label_ar' : 'label', 'scope'),
            ],
        ];
    }

    /**
     * @param  array{groups: list<array<string, mixed>>, warnings: list<array<string, string>>}  $answer
     * @return Generator<int, list<string|null>>
     */
    private static function rows(array $answer, MetricContext $context, bool $arabic): Generator
    {
        foreach ($answer['groups'] as $group) {
            /** @var array<string, mixed> $subject */
            $subject = $group['subject'];
            /** @var array<string, mixed> $year */
            $year = $group['year'];

            $share = $subject['direction'] === BudgetMeasure::DIRECTION_EARN
                ? 'achievement_percent'
                : 'consumption_percent';

            foreach ($group['periods'] as $period) {
                $cells = [
                    'company' => (string) ($subject['company'] ?? $subject['company_id']),
                    'measure' => (string) ($arabic ? $subject['measure_label_ar'] : $subject['measure_label']),
                    'scope' => (string) $subject['scope'],
                    'member' => ($arabic ? $subject['member_label_ar'] ?? null : null) ?? $subject['member_label'] ?? (string) $subject['member_key'],
                    'period' => PeriodName::between((string) $period['period']['start'], (string) $period['period']['end'], $arabic ? 'ar' : 'en'),
                    'currency' => (string) $subject['currency'],

                    'budget' => self::decimal($period['budget'] ?? null),
                    'actual' => self::decimal($period['actual'] ?? null),
                    'variance' => self::decimal($period['variance'] ?? null),
                    'variance_percent' => self::decimal($period['variance_percent'] ?? null),
                    'share_percent' => self::decimal($period[$share] ?? null),
                    'remaining' => self::decimal($period['remaining'] ?? null),
                    'expected_to_date' => self::decimal($period['expected_to_date'] ?? null),
                    'status' => (string) $period['status'],

                    'year_budget' => self::decimal($year['budget'] ?? null),
                    'year_actual' => self::decimal($year['actual_to_date'] ?? null),
                    'year_forecast' => self::decimal($year['forecast'] ?? null),
                    'year_forecast_variance' => self::decimal($year['forecast_variance'] ?? null),

                    'notes' => self::whatIsMissing($period, $year, $arabic),
                    'estimate' => $period['actual'] instanceof Metric && $period['actual']->isEstimated()
                        ? $period['actual']->basisIn($arabic ? 'ar' : 'en')
                        : null,
                ];

                yield array_map(
                    static fn (array $c) => $cells[$c['key']] ?? null,
                    self::COLUMNS,
                );
            }
        }
    }

    /** A figure's value, or nothing at all where it was withheld. Never a stand-in zero. */
    private static function decimal(mixed $metric): ?string
    {
        return $metric instanceof Metric && $metric->isAvailable() ? $metric->decimal() : null;
    }

    /**
     * Every reason a cell on this row is empty, once each.
     *
     * @param  array<string, mixed>  $period
     * @param  array<string, mixed>  $year
     */
    private static function whatIsMissing(array $period, array $year, bool $arabic): ?string
    {
        $reasons = [];

        foreach ([...array_values($period), ...array_values($year)] as $value) {
            if ($value instanceof Metric && ! $value->isAvailable()) {
                $reasons[(string) $value->reason] = (string) $value->explained()[$arabic ? 'ar' : 'en'];
            }
        }

        if ($reasons === []) {
            return null;
        }

        return implode(' ', array_values($reasons));
    }

    /**
     * @param  array{groups: list<array<string, mixed>>, warnings: list<array<string, string>>}  $answer
     * @return list<string>
     */
    private static function notes(array $answer, MetricContext $context, bool $arabic): array
    {
        $notes = [
            $arabic
                ? 'أعمدة الميزانية خطة إدارية خاصة بهذه المنصة ولم تُقيَّد محاسبياً ولم تُكتب في أودو. والأعمدة الفعلية وحدها أرقام من السجلات.'
                : 'The budget columns are this platform\'s own management plan. They were never posted to any ledger and never written to Odoo. Only the actual columns are figures from the records.',
            $arabic
                ? 'أرقام نهاية العام تقديرات بوتيرة خطية: ما تحقق من العام حتى تاريخه موسَّعاً على العام كله. وليست تنبؤاً بالنشاط القادم.'
                : 'The year-end columns are straight-line run-rate estimates: the year to date scaled to the whole year. They are not a forecast of future trading.',
            $arabic
                ? 'الخلية الفارغة ليست صفراً. تعني أن الرقم تعذّرت قراءته، والسبب في عمود الملاحظات.'
                : 'An empty cell is not a nought. It means the figure could not be read, and the reason is in the notes column.',
            $arabic
                ? 'العملة: '.$context->reportingCurrency
                : 'Reporting currency: '.$context->reportingCurrency,
        ];

        foreach ($answer['warnings'] as $warning) {
            $notes[] = (string) ($arabic ? $warning['message_ar'] : $warning['message']);
        }

        return $notes;
    }
}
