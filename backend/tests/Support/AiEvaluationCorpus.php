<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Tax\TaxCategory;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceTax;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use App\Models\Tax;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The AI evaluation fixture: one small business, written down by hand, so the expected answers
 * can be arithmetic rather than a recording of what the code did.
 *
 * V2.1 §24 asks for an evaluation framework whose *"expected results"* are derived
 * *"independently from hand-calculated business fixtures"*. That rules out the obvious
 * shortcut — running the assistant, reading what came back and pasting it in as the
 * expectation — because a suite built that way agrees with today's defects as readily as with
 * today's correct answers. So this file states the documents, and
 * `AiEvaluationCorpus::cases()` states the sums over them, each with its working in `why`.
 *
 * ## The business
 *
 * Two companies on one connection, both keeping their books in Kuwaiti dinars, with a third
 * set of documents in dollars so the conversion cases have something to convert. Three
 * products across two brands, three customers, and documents in three whole months:
 *
 * | Month | What it is called below |
 * |---|---|
 * | three months ago | `M1` |
 * | two months ago | `M2` |
 * | last month | `M3` |
 *
 * Relative rather than absolute, because the periods a person asks about are relative — "last
 * month", "this quarter" — and a fixture pinned to 2025 would stop matching them. The figures
 * are nevertheless stable, because every expectation is a sum of the subtotals written here
 * and not of anything derived from today's date.
 *
 * ## The orders (Alpha)
 *
 * | Order | Month | Customer | Product | Qty | Unit | Net |
 * |---|---|---|---|---:|---:|---:|
 * | SO/8001 | M1 | Gulf Trading Co | Pressure gauge | 2 | 300.000 | 600.000 |
 * | SO/8002 | M1 | Marina Supplies | Caliper set | 4 | 100.000 | 400.000 |
 * | SO/8003 | M2 | Gulf Trading Co | Torque wrench | 3 | 200.000 | 600.000 |
 * | SO/8004 | M2 | Desert Works | Pressure gauge | 1 | 300.000 | 300.000 |
 * | SO/8005 | M3 | Gulf Trading Co | Pressure gauge | 5 | 300.000 | 1,500.000 |
 * | SO/8006 | M3 | Marina Supplies | Caliper set | 2 | 100.000 | 200.000 |
 * | SO/8007 | M3 | Gulf Trading Co | Torque wrench | 1 | 200.000 | 200.000 |
 *
 * ## The orders (Beta)
 *
 * | Order | Month | Customer | Product | Qty | Unit | Net |
 * |---|---|---|---|---:|---:|---:|
 * | SO/8008 | M3 | Gulf Trading Co | Pressure gauge | 10 | 300.000 | 3,000.000 |
 *
 * One order, deliberately large: a company-comparison answer that silently reported one
 * company's figure for both would be indistinguishable from a correct one if the two were
 * close, and is obvious when they are not.
 *
 * ## The invoices (Alpha)
 *
 * | Document | Month | Customer | Net | Tax at 5% | Total | Residual |
 * |---|---|---|---:|---:|---:|---:|
 * | INV/9001 | M2 | Gulf Trading Co | 1,000.000 | 50.000 | 1,050.000 | 0.000 |
 * | INV/9002 | M3 | Gulf Trading Co | 2,000.000 | 100.000 | 2,100.000 | 2,100.000 |
 * | INV/9003 | M3 | Marina Supplies | 500.000 | 25.000 | 525.000 | 525.000 |
 * | RINV/9004 | M3 | Marina Supplies | −100.000 | −5.000 | −105.000 | 0.000 |
 *
 * The last is a credit note, and it is in the fixture because a refund that is added rather
 * than subtracted is the commonest way a net figure goes wrong.
 *
 * ## Payments (Alpha, M3)
 *
 * | Payment | Kind | Amount |
 * |---|---|---:|
 * | PAY/7001 | customer payment, Gulf Trading Co | 1,050.000 |
 * | PAY/7002 | internal transfer | 999.000 |
 *
 * The transfer is there to be excluded. Counting a company's own movements between its own
 * accounts as money collected from customers is FIN-02, and it is in the fixture so the
 * corpus can keep asserting it was fixed.
 *
 * ## The ledger (Alpha)
 *
 * One balanced posted journal entry per month, so `financial_audit` has something to examine
 * and reads clean. Defects are not planted here: `FinancialAuditTest` plants one per check and
 * is the place for that. What this fixture tests is that a clean set of books is reported as
 * clean rather than as nothing at all.
 */
final class AiEvaluationCorpus
{
    /** The tax rate every taxed document in the fixture carries. */
    public const TAX_RATE = '5.00';

    public const GULF = 501;

    public const MARINA = 502;

    public const DESERT = 503;

    /**
     * Every case. One question, one expectation, and the working that produced it.
     *
     * Grouped by the categories V2.1 §24 names. The grouping is a reading aid: the driver runs
     * them all the same way.
     *
     * @return list<array<string, mixed>>
     */
    public static function cases(): array
    {
        return array_merge(
            self::metricLookup(),
            self::periodHandling(),
            self::comparison(),
        );
    }

    /**
     * Asking for one figure, by name, and getting that figure.
     *
     * The least interesting category and the one most worth having: everything else is built on
     * the assumption that a metric means the same thing when the assistant reads it as when the
     * dashboard does.
     *
     * @return list<array<string, mixed>>
     */
    private static function metricLookup(): array
    {
        return [
            [
                'id' => 'metric-01',
                'lang' => 'en',
                'ask' => 'What was revenue last month?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '1900.000']],
                'why' => 'M3 orders: SO/8005 1,500.000 + SO/8006 200.000 + SO/8007 200.000 = 1,900.000.',
            ],
            [
                'id' => 'metric-02',
                'lang' => 'ar',
                'ask' => 'كم عدد الطلبات في الشهر الماضي؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['order_count'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['order_count' => 3]],
                'why' => 'Three orders are dated in M3 for Alpha: SO/8005, SO/8006, SO/8007.',
            ],
            [
                'id' => 'metric-03',
                'lang' => 'en',
                'ask' => 'How many different customers bought from us last month?',
                'task' => 'customer',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['customer_count'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['customer_count' => 2]],
                'why' => 'M3 orders name Gulf Trading Co (twice) and Marina Supplies: two distinct customers, not three orders.',
            ],
            [
                'id' => 'metric-04',
                'lang' => 'ar',
                'ask' => 'ما متوسط قيمة الطلب الشهر الماضي؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['average_order_value'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['average_order_value' => '633.333']],
                'why' => '1,900.000 over three orders = 633.3333…, at the dinar\'s three decimals 633.333.',
            ],
            [
                'id' => 'metric-05',
                'lang' => 'en',
                'ask' => 'What was our gross profit last month?',
                'task' => 'profitability',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['gross_profit'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['gross_profit' => '680.000']],
                'why' => 'Gauge 5 × (300 − 200) = 500; caliper 2 × (100 − 50) = 100; wrench 1 × (200 − 120) = 80. 500 + 100 + 80 = 680.000.',
            ],
            [
                'id' => 'metric-06',
                'lang' => 'ar',
                'ask' => 'كم كانت تكلفة المبيعات الشهر الماضي؟',
                'task' => 'profitability',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['cost_of_sales'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['cost_of_sales' => '1220.000']],
                'why' => '5 × 200 + 2 × 50 + 1 × 120 = 1,000 + 100 + 120 = 1,220.000.',
            ],
            [
                'id' => 'metric-07',
                'lang' => 'en',
                'ask' => 'What margin did we make last month?',
                'task' => 'profitability',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['margin_percent'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['margin_percent' => '35.79']],
                'why' => '680 ÷ 1,900 = 0.357894…, i.e. 35.7894…%, reported to two places as 35.79. Recomputed from the two totals, never averaged across rows.',
            ],
            [
                'id' => 'metric-08',
                'lang' => 'ar',
                'ask' => 'ما إجمالي ما فوترناه الشهر الماضي؟',
                'task' => 'invoicing',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['invoiced_total'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['invoiced_total' => '2400.000']],
                'why' => 'INV/9002 2,000.000 + INV/9003 500.000 − credit note RINV/9004 100.000 = 2,400.000. The refund subtracts.',
            ],
            [
                'id' => 'metric-09',
                'lang' => 'en',
                'ask' => 'How many invoices did we issue last month?',
                'task' => 'invoicing',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['invoice_count'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['invoice_count' => 3]],
                'why' => 'Two invoices and one credit note are three documents; the count counts documents, and the refund is one of them.',
            ],
            [
                'id' => 'metric-10',
                'lang' => 'ar',
                'ask' => 'كم بلغت المبيعات المفوترة شاملة الضريبة الشهر الماضي؟',
                // Sales, not invoicing and not tax: the subject of the sentence is المبيعات, and
                // المفوترة and شاملة الضريبة are the basis it is asked on. A question whose
                // subject is the invoice itself — metric-08's ما إجمالي ما فوترناه — is the
                // invoicing one.
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['invoiced_total_incl_tax'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['invoiced_total_incl_tax' => '2520.000']],
                'why' => '2,100.000 + 525.000 − 105.000 = 2,520.000, which is the net 2,400.000 plus the recorded tax 120.000.',
            ],
            [
                'id' => 'metric-11',
                'lang' => 'en',
                'ask' => 'What is the average selling price across last month?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['average_selling_price'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['average_selling_price' => '237.500']],
                'why' => '1,900.000 over 8 units = 237.5 exactly. Not the mean of 300, 100 and 200, which would be 200 and would weight a one-unit line like a five-unit one.',
            ],
            [
                'id' => 'metric-12',
                'lang' => 'ar',
                'ask' => 'كم عدد بنود الطلبات الشهر الماضي؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['line_count'], 'range' => 'last_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['line_count' => 3]],
                'why' => 'One line per order in the fixture, so three lines in M3 — the same as the order count here, and deliberately so: a fixture where they differ would hide a confusion between them, and `metric-09` versus `metric-02` already separates documents from orders.',
            ],
            [
                'id' => 'metric-13',
                'lang' => 'en',
                'ask' => 'What did we sell three months ago?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'custom', 'start' => self::month(3)->format('Y-m-d'), 'end' => self::month(3)->endOfMonth()->format('Y-m-d')],
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '1000.000']],
                'why' => 'M1: SO/8001 600.000 + SO/8002 400.000 = 1,000.000.',
            ],
            [
                'id' => 'metric-14',
                'lang' => 'ar',
                'ask' => 'كم كان الإيراد قبل شهرين؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'custom', 'start' => self::month(2)->format('Y-m-d'), 'end' => self::month(2)->endOfMonth()->format('Y-m-d')],
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '900.000']],
                'why' => 'M2: SO/8003 600.000 + SO/8004 300.000 = 900.000.',
            ],
            [
                'id' => 'metric-15',
                'lang' => 'en',
                'ask' => 'Which metrics can I ask you about?',
                'task' => null,
                'tool' => 'list_metrics',
                'arguments' => [],
                'reader' => 'alpha',
                'expect' => ['measured' => [], 'classification' => 'public'],
                'why' => 'A catalogue of definitions holds no figure, so nothing in it can ground a number in prose. It is public because a metric\'s name and description are not business data.',
            ],
            [
                'id' => 'metric-16',
                'lang' => 'ar',
                'ask' => 'ما هو تعريف الإيراد عندكم؟',
                'task' => 'sales',
                'tool' => 'list_metrics',
                'arguments' => [],
                'reader' => 'alpha',
                'expect' => ['holds' => ['revenue', 'invoiced_total']],
                'why' => 'The question is about a definition, not a figure, and both order revenue and the invoiced figure must be listed: the two are different measures and the catalogue is where that is stated.',
            ],
        ];
    }

    /**
     * A custom range, written the way the tool's schema asks for it.
     *
     * The fixture is seeded relative to today, so a case that needs an exact window computes it
     * from the same helpers the fixture used rather than naming a date that would go stale.
     *
     * @return array<string, string>
     */
    private static function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return ['range' => 'custom', 'start' => $from->format('Y-m-d'), 'end' => $to->format('Y-m-d')];
    }

    /**
     * Which days a question means, and what happens when it means days the system cannot accept.
     *
     * A figure is only as good as its period, and most of the ways an assistant gets a figure
     * wrong are really ways it got the period wrong: a month that is not a whole month, a window
     * the engine quietly widened, a granularity nobody chose.
     *
     * @return list<array<string, mixed>>
     */
    private static function periodHandling(): array
    {
        $m1 = self::month(3);
        $m2 = self::month(2);
        $m3 = self::month(1);

        return [
            [
                'id' => 'period-01',
                'lang' => 'en',
                'ask' => 'What is revenue so far this month?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'this_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '0.000'], 'state' => ['revenue' => 'ok']],
                'why' => 'The fixture stops at the end of last month, so the current month holds no orders. That is a measured nought, not an absence: every sync step is complete, so the engine has read these days and found nothing. The state must be ok, never unavailable.',
            ],
            [
                'id' => 'period-02',
                'lang' => 'ar',
                'ask' => 'كم بلغت الإيرادات في الشهر الحالي حتى الآن؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'this_month'],
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '0.000'], 'state' => ['revenue' => 'ok']],
                'why' => 'The same measured nought, asked in Arabic. A different answer in the two languages would mean the period was resolved from the question rather than from the argument.',
            ],
            [
                'id' => 'period-03',
                'lang' => 'en',
                'ask' => 'What was revenue between the first and the last day of last month?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between($m3, $m3->endOfMonth()),
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '1900.000'], 'period' => ['preset' => 'custom']],
                'why' => 'Naming the first and last day of M3 by hand must give exactly what the last_month preset gives: 1,500.000 + 200.000 + 200.000 = 1,900.000. If the two disagree, one of them is not the month.',
            ],
            [
                'id' => 'period-04',
                'lang' => 'ar',
                'ask' => 'ما إجمالي الإيرادات خلال الأشهر الثلاثة المكتملة الأخيرة؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between($m1, $m3->endOfMonth()),
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '3800.000']],
                'why' => 'M1 1,000.000 + M2 900.000 + M3 1,900.000 = 3,800.000. Revenue is additive across time, so the three months must sum.',
            ],
            [
                'id' => 'period-05',
                'lang' => 'en',
                'ask' => 'How much did we sell on the tenth of last month?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between(self::dayIn(1), self::dayIn(1)),
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '1900.000'], 'period' => ['days' => 1]],
                'why' => 'Every M3 order is dated the tenth, so one day holds the whole month: 1,900.000. A range of one day must be one day, not a day widened to its week.',
            ],
            [
                'id' => 'period-06',
                'lang' => 'ar',
                'ask' => 'وكم كانت المبيعات في اليوم السابق له؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between(self::dayIn(1)->subDay(), self::dayIn(1)->subDay()),
                'reader' => 'alpha',
                'expect' => ['figures' => ['revenue' => '0.000'], 'state' => ['revenue' => 'ok']],
                'why' => 'The ninth holds nothing. The pair with period-05 is the point: a neighbouring day must not inherit the tenth\'s orders.',
            ],
            [
                'id' => 'period-07',
                'lang' => 'en',
                'ask' => 'Show me revenue for the last twelve months.',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'last_12_months'],
                'reader' => 'alpha',
                'expect' => ['refused' => 'is not a period this system knows'],
                'why' => 'There is no last_12_months preset. A period the system does not hold must be refused by name, with the list of the ones it does hold, rather than silently resolved to something near it.',
            ],
            [
                'id' => 'period-08',
                'lang' => 'en',
                'ask' => 'What was revenue from 01/11/2026 to 30/11/2026?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'custom', 'start' => '01/11/2026', 'end' => '30/11/2026'],
                'reader' => 'alpha',
                'expect' => ['refused' => 'YYYY-MM-DD'],
                'why' => 'A day-first date is ambiguous and must be refused rather than read. 01/11 is the first of November to one reader and the eleventh of January to another, and the two answers are different money.',
            ],
            [
                'id' => 'period-09',
                'lang' => 'ar',
                'ask' => 'أعطني الإيرادات من بداية الشهر الماضي.',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'custom', 'start' => $m3->format('Y-m-d')],
                'reader' => 'alpha',
                'expect' => ['refused' => 'needs both start and end'],
                'why' => 'A custom range with only one end is not a range. Guessing the other end — today, the end of that month — is the engine choosing a period the reader did not.',
            ],
            [
                'id' => 'period-10',
                'lang' => 'en',
                'ask' => 'Give me revenue over the last six years.',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between($m3->subYears(6), $m3->endOfMonth()),
                'reader' => 'alpha',
                'expect' => ['refused' => 'longer than five years'],
                'why' => 'Five years is the documented ceiling. A window past it must be refused with its reason, not truncated to five and answered as though six were read.',
            ],
            [
                'id' => 'period-11',
                'lang' => 'en',
                'ask' => 'Break last month\'s revenue down over time for me.',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between($m3, $m3->endOfMonth()),
                'reader' => 'alpha',
                'expect' => ['period' => ['granularity' => 'day'], 'figures' => ['revenue' => '1900.000']],
                'why' => 'A month is about thirty days, and the documented rule puts anything up to sixty-two days on a daily grain. Choosing weeks here would hide which day the business trades on.',
            ],
            [
                'id' => 'period-12',
                'lang' => 'en',
                'ask' => 'What did revenue look like over the past year?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'last_365_days'],
                'reader' => 'alpha',
                'expect' => ['period' => ['granularity' => 'week'], 'figures' => ['revenue' => '3800.000']],
                'why' => 'The total is the fixture\'s whole history: 1,000.000 + 900.000 + 1,900.000 = 3,800.000. The granularity is the finding this case was written to pin down. Two ladders answer "what bucket suits this period" in this codebase and they disagree between a hundred and eighty and three hundred and seventy days: DateRange::granularity() says week, Grain::suggest() says month, and the payload a reader sees is built from the first while the Statistics Centre, the report definitions and the forecast tool all use the second. A year therefore reads as fifty-two weekly points here and twelve monthly ones there. The case asserts what the payload actually promises today — week — and the divergence is recorded as grain-two-ladders in the gap register rather than papered over here.',
            ],
            [
                'id' => 'period-13',
                'lang' => 'ar',
                'ask' => 'وزّع لي الإيرادات على مدى أربعة أشهر.',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between($m1->subMonthNoOverflow(), $m3->endOfMonth()),
                'reader' => 'alpha',
                'expect' => ['period' => ['granularity' => 'week'], 'figures' => ['revenue' => '3800.000']],
                'why' => 'Four months is around a hundred and twenty days, which the rule puts between sixty-two and a hundred and eighty: weekly. The extra month holds nothing, so the total is unchanged at 3,800.000.',
            ],
            [
                'id' => 'period-14',
                'lang' => 'en',
                'ask' => 'Walk me through that single day of sales hour by hour.',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue']] + self::between(self::dayIn(1), self::dayIn(1)),
                'reader' => 'alpha',
                'expect' => ['period' => ['granularity' => 'hour']],
                'why' => 'One day is inside the two-day line, so the grain is hourly. This is the only grain a reader can ask for that the fixture cannot fill meaningfully, and it must still be the grain chosen.',
            ],
            [
                'id' => 'period-15',
                'lang' => 'en',
                'ask' => 'Anything sold today?',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue', 'order_count'], 'range' => 'today'],
                'reader' => 'alpha',
                'expect' => [
                    'figures' => ['revenue' => '0.000', 'order_count' => 0],
                    'period' => ['days' => 1, 'preset' => 'today'],
                ],
                'why' => 'Today is one day in Kuwait time and holds nothing. Both a money metric and a count must read nought, and the count must not carry a currency.',
            ],
            [
                'id' => 'period-16',
                'lang' => 'ar',
                'ask' => 'كم عدد الطلبات خلال الشهرين الماضيين؟',
                'task' => 'sales',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['order_count']] + self::between($m2, $m3->endOfMonth()),
                'reader' => 'alpha',
                'expect' => ['figures' => ['order_count' => 5]],
                'why' => 'M2 holds SO/8003 and SO/8004, M3 holds SO/8005, SO/8006 and SO/8007: five orders. A count of documents is additive across months even though a count of customers is not.',
            ],
        ];
    }

    /**
     * Two periods, and the movement between them.
     *
     * The trap this category is built around is that a comparison is not a subtraction. A ratio
     * moves in points, not per cent; a count of customers cannot be summed; and whether a
     * movement is good news depends on the metric, not on its sign.
     *
     * @return list<array<string, mixed>>
     */
    private static function comparison(): array
    {
        $m2 = self::month(2);

        return [
            [
                'id' => 'compare-01',
                'lang' => 'en',
                'ask' => 'How did last month compare with the month before it?',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['revenue' => [
                        'current' => '1900.000',
                        'comparison' => '900.000',
                        'absolute' => '1000.000',
                        'percent' => '111.11',
                        'direction' => 'up',
                        'favourable' => true,
                    ]],
                ],
                'why' => 'M3 1,900.000 against M2 900.000. The difference is 1,000.000 and 1,000 ÷ 900 = 111.111…%, which rounds to 111.11. More revenue is good news, so favourable is true.',
            ],
            [
                'id' => 'compare-02',
                'lang' => 'ar',
                'ask' => 'كيف يقارَن الشهر الماضي بالشهر الذي سبقه؟',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['revenue' => ['absolute' => '1000.000', 'percent' => '111.11', 'direction' => 'up']],
                ],
                'why' => 'The same movement asked in Arabic. The figures are language-independent; only the wording around them may change.',
            ],
            [
                'id' => 'compare-03',
                'lang' => 'en',
                'ask' => 'Compare the month before last against the period that preceded it.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'compare' => 'previous_period'] + self::between($m2, $m2->endOfMonth()),
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['revenue' => [
                        'current' => '900.000',
                        'comparison' => '1000.000',
                        'absolute' => '-100.000',
                        'percent' => '-10.00',
                        'direction' => 'down',
                        'favourable' => false,
                    ]],
                ],
                'why' => 'M2 is 900.000. Its preceding window of the same length ends the day before M2 begins and reaches back across M1\'s tenth, so it holds SO/8001 600.000 + SO/8002 400.000 = 1,000.000. The difference is −100.000 and −100 ÷ 1,000 = −10.00%. Falling revenue is not good news.',
            ],
            [
                'id' => 'compare-04',
                'lang' => 'en',
                'ask' => 'Compare last month against the same month one year earlier.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'last_month', 'compare' => 'same_period_last_year'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['revenue' => [
                        'current' => '1900.000',
                        'comparison' => '0.000',
                        'absolute' => '1900.000',
                        'direction' => 'up',
                    ]],
                ],
                'why' => 'The fixture begins three months ago, so the same month last year holds nothing at all. The movement is the whole of the current figure, and a percentage from a base of nought has no meaning worth printing.',
            ],
            [
                'id' => 'compare-05',
                'lang' => 'ar',
                'ask' => 'قارن الشهر الماضي بالشهر السابق شهراً بشهر.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['revenue'], 'range' => 'last_month', 'compare' => 'month_over_month'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['revenue' => ['current' => '1900.000', 'comparison' => '900.000', 'absolute' => '1000.000']],
                ],
                'why' => 'For a whole calendar month, month-over-month and previous-period must land on the same window. If they differ, one of the two is not reading a calendar month.',
            ],
            [
                'id' => 'compare-06',
                'lang' => 'en',
                'ask' => 'Did we write more orders last month than the month before?',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['order_count'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['order_count' => [
                        'current' => 3,
                        'comparison' => 2,
                        'absolute' => 1,
                        'percent' => '50.00',
                        'direction' => 'up',
                    ]],
                ],
                'why' => 'Three M3 orders against two in M2. One more is 50.00% more, and a count must come back without a currency attached to it.',
            ],
            [
                'id' => 'compare-07',
                'lang' => 'en',
                'ask' => 'Compare how many customers bought last month with the month before.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['customer_count'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['customer_count' => [
                        'current' => 2,
                        'comparison' => 2,
                        'absolute' => 0,
                        'direction' => 'flat',
                    ]],
                ],
                'why' => 'Two distinct buyers each month — Gulf and Marina in M3, Gulf and Desert in M2 — so the movement is nought even though the customers are not the same people. A distinct count is not additive, and the two months must not be summed to four.',
            ],
            [
                'id' => 'compare-08',
                'lang' => 'en',
                'ask' => 'Compare last month\'s margin with the month before.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['margin_percent'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['margin_percent' => [
                        'current' => '35.79',
                        'comparison' => '37.78',
                        'points' => '-1.99',
                        'direction' => 'down',
                        'favourable' => false,
                    ]],
                ],
                'why' => 'M3: profit 680.000 on revenue 1,900.000 = 35.789…% → 35.79. M2: profit 340.000 on 900.000 = 37.777…% → 37.78. A ratio moves in points, not per cent: 35.79 − 37.78 = −1.99 points. Reporting that as a percentage change would be a different and wrong number.',
            ],
            [
                'id' => 'compare-09',
                'lang' => 'ar',
                'ask' => 'قارن هامش الربح بين الشهرين الأخيرين.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['margin_percent'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => ['compare' => ['margin_percent' => ['points' => '-1.99', 'direction' => 'down']]],
                'why' => 'The same movement in points, asked in Arabic. The Arabic answer must not quietly switch to a per-cent change because the word for points is harder to place in the sentence.',
            ],
            [
                'id' => 'compare-10',
                'lang' => 'en',
                'ask' => 'Compare discounts given last month with the month before.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['discount_amount'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['discount_amount' => [
                        'current' => '0.000',
                        'comparison' => '0.000',
                        'absolute' => '0.000',
                        'direction' => 'flat',
                    ]],
                ],
                'why' => 'No line in the fixture carries a discount, so both periods are nought and the movement is flat. Nought against nought must not become a hundred per cent of anything.',
            ],
            [
                'id' => 'compare-11',
                'lang' => 'en',
                'ask' => 'Which customers grew and which fell away between the two months?',
                'task' => 'customer',
                'tool' => 'query_metrics',
                'arguments' => [
                    'metrics' => ['revenue'],
                    'dimensions' => ['customer'],
                    'range' => 'last_month',
                    'compare' => 'previous_period',
                ],
                'reader' => 'alpha',
                'expect' => ['rowCount' => 3, 'holds' => ['Desert Works', 'Gulf Trading Co', 'Marina Supplies']],
                'why' => 'Gulf bought in both months, Marina only in M3, Desert only in the comparison window. All three must appear: dropping Desert because it bought nothing in the current month would hide exactly the customer the question is about. The question is routed to the customer specialist rather than the comparison one, and that is right: its subject is customers, and the comparison is how it is asked.',
            ],
            [
                'id' => 'compare-12',
                'lang' => 'en',
                'ask' => 'Which product drove the change between the two months?',
                'task' => 'product',
                'tool' => 'query_metrics',
                'arguments' => [
                    'metrics' => ['revenue'],
                    'dimensions' => ['product'],
                    'range' => 'last_month',
                    'compare' => 'previous_period',
                    'sort' => 'revenue',
                    'direction' => 'desc',
                ],
                'reader' => 'alpha',
                'expect' => ['rowCount' => 3, 'holds' => ['Pressure gauge', 'Torque wrench']],
                'why' => 'The gauge went 300.000 → 1,500.000 (+1,200.000), the caliper 0 → 200.000 (+200.000) and the wrench 600.000 → 200.000 (−400.000). The three movements sum to the +1,000.000 of the whole, so each product\'s share of the change is 120%, 20% and −40%. A share above a hundred per cent is correct here and must not be clamped. Like compare-11, this routes to the product specialist: the subject is products.',
            ],
            [
                'id' => 'compare-13',
                'lang' => 'en',
                'ask' => 'Compare how many customers bought with the same month last year.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['customer_count'], 'range' => 'last_month', 'compare' => 'same_period_last_year'],
                'reader' => 'alpha',
                'expect' => [
                    'compare' => ['customer_count' => ['current' => 2, 'comparison' => 0, 'absolute' => 2, 'direction' => 'up']],
                ],
                'why' => 'Two buyers now against none a year ago. The comparison period is genuinely empty rather than unknown, because every sync step is complete, so nought is the measurement.',
            ],
            [
                'id' => 'compare-14',
                'lang' => 'ar',
                'ask' => 'قارن عدد الطلبات بين الشهر الماضي والشهر الذي قبله.',
                'task' => 'comparison',
                'tool' => 'query_metrics',
                'arguments' => ['metrics' => ['order_count'], 'range' => 'last_month', 'compare' => 'previous_period'],
                'reader' => 'alpha',
                'expect' => ['compare' => ['order_count' => ['current' => 3, 'comparison' => 2, 'percent' => '50.00']]],
                'why' => 'Three against two in Arabic. A count under comparison must stay a count: no currency, no decimals.',
            ],
        ];
    }

    /** The month a case means by `M1`, `M2`, `M3`: a whole month, three, two and one back. */
    public static function month(int $back): CarbonImmutable
    {
        return CarbonImmutable::now()->subMonthsNoOverflow($back)->startOfMonth();
    }

    /** A day inside that month, far enough in that no timezone reading can move it out. */
    public static function dayIn(int $back): CarbonImmutable
    {
        return self::month($back)->addDays(9);
    }

    /**
     * Write the fixture.
     *
     * @param  array{alpha: Company, beta: Company}  $companies
     */
    public static function seed(int $connectionId, array $companies): void
    {
        $alpha = $companies['alpha'];
        $beta = $companies['beta'];

        self::partners($connectionId);
        $products = self::products($connectionId);
        self::orders($connectionId, $alpha, $beta, $products);
        self::invoices($connectionId, $alpha);
        self::payments($connectionId, $alpha);
        self::taxSettings($alpha);
        self::ledger($connectionId, $alpha);
        self::checkpoints($connectionId, [$alpha, $beta]);
    }

    private static function partners(int $connectionId): void
    {
        foreach ([
            self::GULF => 'Gulf Trading Co',
            self::MARINA => 'Marina Supplies',
            self::DESERT => 'Desert Works',
        ] as $odooId => $name) {
            Partner::withoutGlobalScopes()->firstOrCreate(
                ['odoo_connection_id' => $connectionId, 'odoo_id' => $odooId],
                [
                    'company_id' => null,
                    'commercial_partner_odoo_id' => $odooId,
                    'name' => $name,
                    'display_name' => $name,
                    'is_company' => true,
                    'is_customer' => true,
                    'is_supplier' => false,
                    'customer_rank' => 1,
                    'supplier_rank' => 0,
                    'country_code' => 'KW',
                    'country_name' => 'Kuwait',
                    'active' => true,
                    'synced_at' => now(),
                ],
            );
        }
    }

    /** @return array<string, Product> */
    private static function products(int $connectionId): array
    {
        $hydratech = ProductBrand::query()->firstOrCreate(
            ['slug' => 'hydratech'],
            ['name' => 'Hydratech', 'name_ar' => 'هايدراتك', 'is_active' => true, 'sort_order' => 1],
        );

        $steelline = ProductBrand::query()->firstOrCreate(
            ['slug' => 'steelline'],
            ['name' => 'Steelline', 'name_ar' => 'ستيل لاين', 'is_active' => true, 'sort_order' => 2],
        );

        $made = [];

        foreach ([
            ['gauge', 8101, 'Pressure gauge', 'SKU-001', $hydratech->id, '300.000', '200.000'],
            ['caliper', 8102, 'Caliper set', 'SKU-002', $hydratech->id, '100.000', '50.000'],
            ['wrench', 8103, 'Torque wrench', 'SKU-003', $steelline->id, '200.000', '120.000'],
        ] as [$key, $odooId, $name, $code, $brandId, $price, $cost]) {
            $made[$key] = Product::withoutGlobalScopes()->firstOrCreate(
                ['odoo_connection_id' => $connectionId, 'odoo_id' => $odooId],
                [
                    'company_id' => null,
                    'name' => $name,
                    'default_code' => $code,
                    'product_brand_id' => $brandId,
                    'product_type' => 'consu',
                    'is_storable' => true,
                    'uom_name' => 'Units',
                    'list_price' => $price,
                    'standard_price' => $cost,
                    'currency_code' => 'KWD',
                    'active' => true,
                    'synced_at' => now(),
                ],
            );
        }

        return $made;
    }

    /** @param  array<string, Product>  $products */
    private static function orders(int $connectionId, Company $alpha, Company $beta, array $products): void
    {
        $rows = [
            // [odooId, company, monthsBack, partner, partnerName, product, qty, unit]
            [8001, $alpha, 3, self::GULF, 'Gulf Trading Co', 'gauge', '2', '300.000'],
            [8002, $alpha, 3, self::MARINA, 'Marina Supplies', 'caliper', '4', '100.000'],
            [8003, $alpha, 2, self::GULF, 'Gulf Trading Co', 'wrench', '3', '200.000'],
            [8004, $alpha, 2, self::DESERT, 'Desert Works', 'gauge', '1', '300.000'],
            [8005, $alpha, 1, self::GULF, 'Gulf Trading Co', 'gauge', '5', '300.000'],
            [8006, $alpha, 1, self::MARINA, 'Marina Supplies', 'caliper', '2', '100.000'],
            [8007, $alpha, 1, self::GULF, 'Gulf Trading Co', 'wrench', '1', '200.000'],
            [8008, $beta, 1, self::GULF, 'Gulf Trading Co', 'gauge', '10', '300.000'],
        ];

        foreach ($rows as [$odooId, $company, $back, $partner, $partnerName, $productKey, $qty, $unit]) {
            $product = $products[$productKey];
            $net = (string) (((float) $qty) * ((float) $unit));
            $on = self::dayIn($back);

            $order = SalesOrder::withoutGlobalScopes()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId,
                'company_id' => $company->id,
                'name' => 'SO/'.$odooId,
                'partner_odoo_id' => $partner,
                'commercial_partner_odoo_id' => $partner,
                'partner_name' => $partnerName,
                'date_order' => $on->format('Y-m-d').' 09:00:00',
                'state' => 'sale',
                'invoice_status' => 'invoiced',
                'delivery_status' => 'full',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_untaxed' => $net,
                'amount_tax' => '0',
                'amount_total' => $net,
                'salesperson_odoo_id' => 7,
                'salesperson_name' => 'Noura',
                'synced_at' => now(),
            ]);

            SalesOrderItem::withoutGlobalScopes()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId * 10,
                'sales_order_id' => $order->id,
                'order_odoo_id' => $order->odoo_id,
                'company_id' => $company->id,
                'product_id' => $product->id,
                'product_odoo_id' => $product->odoo_id,
                'product_brand_id' => $product->product_brand_id,
                'name' => $product->name,
                'product_uom_qty' => $qty,
                'qty_delivered' => $qty,
                'qty_invoiced' => $qty,
                'price_unit' => $unit,
                'discount' => '0',
                'price_subtotal' => $net,
                'price_tax' => '0',
                'price_total' => $net,
                'purchase_price' => $product->standard_price,
                'currency_code' => 'KWD',
                'sequence' => 10,
                'order_date' => $order->date_order,
                'synced_at' => now(),
            ]);
        }
    }

    private static function invoices(int $connectionId, Company $alpha): void
    {
        $tax = Tax::withoutGlobalScopes()->firstOrCreate(
            ['odoo_connection_id' => $connectionId, 'odoo_id' => 4001],
            [
                'company_id' => $alpha->id,
                'name' => 'VAT 5%',
                'invoice_label' => 'VAT 5%',
                'type_tax_use' => 'sale',
                'amount_type' => 'percent',
                'tax_scope' => null,
                'amount' => self::TAX_RATE,
                'price_include' => false,
                'include_base_amount' => false,
                'country_code' => 'KW',
                'sequence' => 1,
                'active' => true,
                'classification' => 'standard',
                'synced_at' => now(),
            ],
        );

        // The Tax Centre reports an uncategorised tax as a finding, and rightly so: its amounts
        // would be grouped as "not categorised" until the owner chooses. The fixture's books are
        // meant to read clean, so the one tax it uses carries its category.
        DB::table('tax_category_assignments')->updateOrInsert(
            ['tax_id' => $tax->id],
            [
                'company_id' => $alpha->id,
                'category' => TaxCategory::STANDARD,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        $rows = [
            // [odooId, name, type, monthsBack, partner, partnerName, net, taxAmount, residual, sign]
            [9001, 'INV/9001', 'out_invoice', 2, self::GULF, 'Gulf Trading Co', '1000.000', '50.000', '0.000', 1],
            [9002, 'INV/9002', 'out_invoice', 1, self::GULF, 'Gulf Trading Co', '2000.000', '100.000', '2100.000', 1],
            [9003, 'INV/9003', 'out_invoice', 1, self::MARINA, 'Marina Supplies', '500.000', '25.000', '525.000', 1],
            [9004, 'RINV/9004', 'out_refund', 1, self::MARINA, 'Marina Supplies', '100.000', '5.000', '0.000', -1],
        ];

        foreach ($rows as [$odooId, $name, $type, $back, $partner, $partnerName, $net, $taxAmount, $residual, $sign]) {
            $total = (string) (((float) $net) + ((float) $taxAmount));
            $on = self::dayIn($back);

            $invoice = Invoice::withoutGlobalScopes()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId,
                'company_id' => $alpha->id,
                'name' => $name,
                'move_type' => $type,
                'state' => 'posted',
                'payment_state' => $residual === '0.000' ? 'paid' : 'not_paid',
                'partner_odoo_id' => $partner,
                'commercial_partner_odoo_id' => $partner,
                'partner_name' => $partnerName,
                'invoice_date' => $on->format('Y-m-d'),
                'date' => $on->format('Y-m-d'),
                'invoice_date_due' => $on->addDays(30)->format('Y-m-d'),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'rate_to_company' => '1.000000000000',
                'amount_untaxed' => $net,
                'amount_tax' => $taxAmount,
                'amount_total' => $total,
                'amount_residual' => $residual,
                'amount_untaxed_signed' => (string) ($sign * (float) $net),
                'amount_total_signed' => (string) ($sign * (float) $total),
                'amount_residual_signed' => (string) ($sign * (float) $residual),
                'journal_odoo_id' => 1,
                'salesperson_odoo_id' => 7,
                'synced_at' => now(),
            ]);

            InvoiceItem::withoutGlobalScopes()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId * 10,
                'invoice_id' => $invoice->id,
                'move_odoo_id' => $odooId,
                'company_id' => $alpha->id,
                'name' => 'Goods',
                'quantity' => '1',
                'price_unit' => $net,
                'discount' => '0',
                'price_subtotal' => $net,
                'price_total' => $total,
                'currency_code' => 'KWD',
                'account_odoo_id' => 400,
                'move_type' => $type,
                'move_state' => 'posted',
                'invoice_date' => $on->format('Y-m-d'),
                'sign' => $sign,
                'synced_at' => now(),
            ]);

            InvoiceTax::withoutGlobalScopes()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId * 100,
                'invoice_id' => $invoice->id,
                'move_odoo_id' => $odooId,
                'company_id' => $alpha->id,
                'tax_id' => $tax->id,
                'tax_odoo_id' => $tax->odoo_id,
                'name' => 'VAT 5%',
                'base_amount_company' => $net,
                'tax_amount_company' => $taxAmount,
                // Facing the document's own direction, which for a credit note means negative,
                // while `invoices.amount_tax` stays positive. That is how Odoo records it, and
                // `SUM(tax_amount * sign) = amount_tax` is the comparison that holds for both
                // kinds of document — verified against 135,000 posted invoices at benchmark
                // volume with no mismatches.
                'tax_amount' => (string) ($sign * (float) $taxAmount),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'move_type' => $type,
                'move_state' => 'posted',
                'invoice_date' => $on->format('Y-m-d'),
                'sign' => $sign,
                'synced_at' => now(),
            ]);
        }
    }

    private static function payments(int $connectionId, Company $alpha): void
    {
        $on = self::dayIn(1);

        foreach ([
            [7001, 'PAY/7001', 'inbound', 'customer', self::GULF, 'Gulf Trading Co', '1050.000', false],
            // The one that must not be counted as money collected from a customer.
            [7002, 'PAY/7002', 'inbound', 'customer', null, null, '999.000', true],
        ] as [$odooId, $name, $type, $partnerType, $partner, $partnerName, $amount, $internal]) {
            Payment::withoutGlobalScopes()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId,
                'company_id' => $alpha->id,
                'name' => $name,
                'payment_type' => $type,
                'partner_type' => $partnerType,
                'partner_odoo_id' => $partner,
                'partner_name' => $partnerName,
                'state' => 'paid',
                'date' => $on->format('Y-m-d'),
                'amount' => $amount,
                'currency_code' => 'KWD',
                'amount_company' => $amount,
                'company_currency_code' => 'KWD',
                'rate_to_company' => '1.000000000000',
                'journal_odoo_id' => 2,
                'journal_type' => 'bank',
                'is_internal_transfer' => $internal,
                'is_reconciled' => true,
                'synced_at' => now(),
            ]);
        }
    }

    /**
     * Alpha is tax registered, and has been since before the fixture's first document.
     *
     * Without this the books are not clean: `TaxConsistency` reports that tax was recorded for a
     * company whose registration this installation knows nothing about, which is a true finding
     * and the wrong baseline for a corpus. A fixture whose audit is already flagged cannot show
     * the difference between an assistant that checked and one that did not. The planted-defect
     * cases live in `FinancialAuditTest`, one per check.
     */
    private static function taxSettings(Company $alpha): void
    {
        CompanyTaxSetting::query()->updateOrCreate(
            ['company_id' => $alpha->id],
            [
                'registration_state' => CompanyTaxSetting::REGISTERED,
                'registered_from' => self::month(12)->format('Y-m-d'),
                'presentation' => 'excluding',
                'prices_include_tax' => false,
                'show_tax_columns' => true,
                'reports_visible' => true,
            ],
        );
    }

    /** One balanced posted entry per month, so an audit has books to read and finds them sound. */
    private static function ledger(int $connectionId, Company $alpha): void
    {
        foreach ([3, 2, 1] as $back) {
            $on = self::dayIn($back);
            $moveOdooId = 6000 + $back;

            $entry = AccountingEntry::withoutGlobalScopes()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $moveOdooId,
                'company_id' => $alpha->id,
                'name' => 'ENT/'.$moveOdooId,
                'move_type' => 'entry',
                'state' => 'posted',
                'date' => $on->format('Y-m-d'),
                'journal_odoo_id' => 3,
                'currency_code' => 'KWD',
                'amount_total_signed' => '400.000',
                'synced_at' => now(),
            ]);

            foreach ([['400.000', '0.000'], ['0.000', '400.000']] as $i => [$debit, $credit]) {
                AccountingEntryLine::withoutGlobalScopes()->create([
                    'odoo_connection_id' => $connectionId,
                    'odoo_id' => $moveOdooId * 10 + $i,
                    'accounting_entry_id' => $entry->id,
                    'move_odoo_id' => $moveOdooId,
                    'company_id' => $alpha->id,
                    'name' => 'Line '.($i + 1),
                    'account_odoo_id' => 400 + $i,
                    'account_code' => '4'.$i.'00',
                    'account_type' => $i === 0 ? 'asset_receivable' : 'income',
                    'internal_group' => $i === 0 ? 'asset' : 'income',
                    'move_name' => 'ENT/'.$moveOdooId,
                    'journal_odoo_id' => 3,
                    'move_state' => 'posted',
                    'date' => $on->format('Y-m-d'),
                    'debit' => $debit,
                    'credit' => $credit,
                    'balance' => (string) ((float) $debit - (float) $credit),
                    'amount_currency' => (string) ((float) $debit - (float) $credit),
                    'currency_code' => 'KWD',
                    'company_currency_code' => 'KWD',
                    'amount_residual' => '0.000',
                    'reconciled' => true,
                    'partner_odoo_id' => self::GULF,
                    'synced_at' => now(),
                ]);
            }
        }
    }

    /** @param  list<Company>  $companies */
    private static function checkpoints(int $connectionId, array $companies): void
    {
        $steps = [
            'sale.order' => 'sale.order',
            'sale.order.line' => 'sale.order.line',
            'sales_orders' => 'sale.order',
            'sales_order_lines' => 'sale.order.line',
            'invoices' => 'account.move',
            'invoice_items' => 'account.move.line',
            'invoice_taxes' => 'account.move.line',
            'taxes' => 'account.tax',
            'payments' => 'account.payment',
            'ledger_lines' => 'account.move.line',
            'reconciliations' => 'account.full.reconcile',
            'currency_rates' => 'res.currency.rate',
            'partners' => 'res.partner',
            'products' => 'product.product',
        ];

        foreach ($companies as $company) {
            foreach ($steps as $stepKey => $model) {
                SyncCheckpoint::query()->updateOrCreate(
                    [
                        'odoo_connection_id' => $connectionId,
                        'company_id' => $company->id,
                        'step_key' => $stepKey,
                    ],
                    [
                        'model' => $model,
                        'last_success_at' => now()->subMinutes(5),
                        'last_attempt_at' => now()->subMinutes(5),
                        'consecutive_failures' => 0,
                        // Complete, so no bucket in the fixture's window is read as unimported.
                        'backfill_complete' => true,
                    ],
                );
            }
        }
    }
}
