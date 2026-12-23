<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf;

use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;

/**
 * V3 §36: what the period would have looked like under different suppositions.
 *
 * ## The baseline is not a second opinion
 *
 * Every simulation starts from {@see FinanceMetrics} — the same six figures the finance screen
 * shows, read through the same permission guards against the same ledger. Nothing here recomputes
 * revenue its own way. An owner who opens the simulator and sees a baseline that disagrees with the
 * dashboard has learnt only that one of the two is wrong, and will not trust either again.
 *
 * It follows that every hole propagates. A reader without `finance.view_profit` gets a baseline
 * whose profit is withheld, and so the simulated profit is withheld too, with the same reason.
 * Where no cost of sales is posted, cost is `no_cost_basis` in both columns. The simulator cannot
 * see further than the dashboard can, and stands in no zeros to fill the gap.
 *
 * ## The arithmetic
 *
 *   revenue′ = revenue × price × discount × volume
 *   cost′    = cost    × volume × purchase_cost
 *   gross′   = revenue′ − cost′
 *   margin′  = gross′ ÷ revenue′ × 100
 *   opex′    = opex × operating_expenses
 *   net′     = gross′ − opex′ − unknown
 *
 * `unknown` is what was spent on expenses whose kind is not known. It is measured, no assumption moves
 * it, and it is taken off the result as it stands.
 *
 * Volume multiplies both sides because selling a tenth more means buying a tenth more; a price
 * change multiplies revenue alone. That is the whole model, and it is deliberately the whole model:
 * §36 asks for *deterministic calculation services*, and every step above is exact decimal
 * arithmetic that two readers asking the same question will always be answered identically.
 *
 * What the model therefore does not know: that a tenth more volume may need a bigger warehouse,
 * that a price rise may cost customers, that some of what sits in operating expenses is rent and
 * some is commission that moves with sales. §36's answer to the second of those is the rule in
 * {@see SimulationEngine::REQUIRES_VOLUME} — a price assumption must say what it supposes about
 * volume. The first and third are stated in the warnings, because a limit an owner can read is
 * worth more than a sophistication they cannot check.
 */
final class SimulationEngine
{
    /** Every simulated figure carries this, and the clients badge an estimated metric. */
    public const BASIS = 'Simulated: this period\'s measured figures with the stated assumptions applied. Not an accounting figure, and not a forecast of a future period.';

    public const BASIS_AR = 'محاكاة: أرقام هذه المدة المقاسة بعد تطبيق الافتراضات المذكورة. ليست رقماً محاسبياً ولا توقّعاً لمدة قادمة.';

    /**
     * Levers that may not be supposed without supposing something about volume.
     *
     * §36: *"Do not assume sales volume remains unchanged unless explicitly selected."* A price rise
     * and a deeper discount are both changes to what a customer is asked to pay, and the one thing
     * everybody knows about that is that it moves how much they buy. So the server refuses a price
     * or discount assumption that arrives on its own, and the refusal says what to send instead:
     * `sales_volume` at nought is a perfectly good answer, and it is now a stated one.
     *
     * A purchase cost or expense assumption is not on this list. What the business pays its
     * suppliers is not visible to its customers, so holding volume there supposes nothing.
     */
    public const REQUIRES_VOLUME = [Lever::SELLING_PRICE, Lever::DISCOUNT];

    public function __construct(private readonly FinanceMetrics $finance) {}

    /**
     * @param  array<int, Assumption>  $assumptions
     * @param  (Closure(Metric): array{tax: Metric, trace: list<array<string, mixed>>})|null  $chargedOn  what the law would take from a net profit, answered by whoever holds the approved rules
     * @return array<string, mixed>
     */
    public function run(MetricContext $context, array $assumptions, ?Closure $chargedOn = null): array
    {
        return $this->under($this->baseline($context), $assumptions, $chargedOn);
    }

    /**
     * The same arithmetic on six figures already in hand.
     *
     * What lets a recorded run be worked out again: the figures it started from are given back to
     * the one method that ever simulates anything, rather than to a second one that would drift.
     *
     * @param  array<string, Metric>  $baseline
     * @param  array<int, Assumption>  $assumptions
     * @param  (Closure(Metric): array{tax: Metric, trace: list<array<string, mixed>>})|null  $chargedOn
     * @return array<string, mixed>
     */
    public function under(array $baseline, array $assumptions, ?Closure $chargedOn = null): array
    {
        $assumptions = array_values($assumptions);

        $scenario = $this->scenario($baseline, $assumptions);
        $impact = $this->impact($baseline, $scenario);

        return [
            'baseline' => $baseline,
            'scenario' => $scenario,
            'impact' => $impact,
            'cash_flow_impact' => $this->cash($impact['net_profit']['change']),
            'break_even' => $this->breakEven($scenario),
            'sensitivity' => $this->sensitivity($baseline, $assumptions, $chargedOn),
            'assumptions' => array_values($assumptions),
            'warnings' => $this->warnings($baseline, $assumptions),

            // Only where somebody can say what the law charges. The six figures above are the
            // finance screen's own and stay before tax, so no reader finds two net profits.
            ...($chargedOn === null ? [] : ['statutory_tax' => $this->statutoryTax($baseline, $scenario, $chargedOn)]),
        ];
    }

    /** A measured amount of sales, as these assumptions would leave it. */
    public function revenueUnder(Metric $measured, array $assumptions): Metric
    {
        return $this->apply($measured, $this->revenueFactor($this->factors(array_values($assumptions))));
    }

    /**
     * Part of one company's sales moved to another, and the six figures of each before and after.
     *
     * The cost of what is sold moves with the sales. Operating expenses stay where they are: this
     * chain cannot tell which of them would follow, and says so.
     *
     * `$addable` is false where the two companies are kept in different Odoo accounts. Figures from
     * two of those are never added, so the receiving side is unavailable rather than a sum.
     *
     * @param  array<string, Metric>  $from
     * @param  array<string, Metric>  $to
     * @param  (Closure(Metric, string): Metric)|null  $inItsMoney  see {@see self::joined()}
     * @return array<string, mixed>
     */
    public function transfer(array $from, array $to, string $sharePercent, bool $addable = true, ?Closure $inItsMoney = null): array
    {
        $leaving = [Assumption::of(Lever::SALES_VOLUME, (string) BigDecimal::of($sharePercent)->negated())];
        $left = $this->scenario($from, $leaving);

        $moved = [
            'revenue' => $this->partOf($from['revenue'], $sharePercent),
            'cost_of_sales' => $this->partOf($from['cost_of_sales'], $sharePercent),
        ];

        $revenue = $this->joined($to['revenue'], $moved['revenue'], $addable, $inItsMoney);
        $cost = $this->joined($to['cost_of_sales'], $moved['cost_of_sales'], $addable, $inItsMoney);
        $gross = $to['gross_profit']->isAvailable() ? $this->difference($revenue, $cost) : $this->withhold($to['gross_profit']);
        $received = [
            'revenue' => $revenue,
            'cost_of_sales' => $cost,
            'gross_profit' => $gross,
            'gross_margin_percent' => $this->margin($gross, $revenue),
            'operating_expenses' => $to['operating_expenses'],
            ...(self::ofUnknownKind($to) === null ? [] : [ExpenseBasis::AMOUNT => self::ofUnknownKind($to)]),
            // Sales that arrive with a cost leave no result here while this side's own cost is not known.
            'net_profit' => match (true) {
                ! $to['net_profit']->isAvailable() => $this->withhold($to['net_profit']),
                ! $gross->isAvailable() && $moved['cost_of_sales']->isAvailable() => $this->withhold($gross),
                default => $this->net($to['net_profit'], $gross, $revenue, $to['operating_expenses'], self::ofUnknownKind($to)),
            },
        ];

        return [
            'moved' => $moved,
            'from' => ['baseline' => $from, 'scenario' => $left, 'impact' => $this->impact($from, $left)],
            'to' => ['baseline' => $to, 'scenario' => $received, 'impact' => $this->impact($to, $received)],
            'note' => 'Sales and the cost of what is sold move together. Operating expenses stay with the company that has them, because these books do not show which would follow.',
            'note_ar' => 'تنتقل المبيعات وتكلفة ما يُباع معاً. أما المصروفات التشغيلية فتبقى عند الشركة التي تتحمّلها، لأن هذه الدفاتر لا تُظهر أيّها ينتقل.',
        ];
    }

    /** A share of a measured figure. */
    public function partOf(Metric $measured, string $sharePercent): Metric
    {
        return $this->apply($measured, BigDecimal::of($sharePercent)->dividedBy(100, 8, RoundingMode::HalfUp));
    }

    /**
     * What one company has, with what another hands it.
     *
     * @param  (Closure(Metric, string): Metric)|null  $inItsMoney  an amount in the currency named, on a rate somebody stated, or the amount as it was where nobody has
     */
    public function joined(Metric $has, Metric $receives, bool $addable = true, ?Closure $inItsMoney = null): Metric
    {
        $a = $has->money();
        $b = $receives->money();

        if (! $has->isAvailable() || $a === null) {
            return $this->withhold($has);
        }

        if (! $receives->isAvailable() || $b === null) {
            return $this->withhold($receives);
        }

        if (! $addable) {
            return Metric::missing(
                Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS,
                'The two companies are kept in different Odoo accounts, and amounts from two accounts are never added together.',
                'الشركتان في حسابين مختلفين على أودو، ولا تُجمع مبالغ حسابين معاً أبداً.',
                ['moved' => $b->toResponseString(), 'moved_currency' => $b->currency],
            );
        }

        if ($a->currency !== $b->currency && $inItsMoney !== null) {
            $b = $inItsMoney($receives, $a->currency)->money() ?? $b;
        }

        if ($a->currency !== $b->currency) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'One company keeps its books in '.$a->currency.' and the other in '.$b->currency.'. They are not added on an unstated rate.',
                ['moved' => $b->toResponseString(), 'moved_currency' => $b->currency],
                'تمسك إحدى الشركتين دفاترها بعملة '.$a->currency.' والأخرى بعملة '.$b->currency.'. ولا تُجمعان بسعر صرف غير مذكور.',
            );
        }

        return Metric::estimated($a->plus($b), self::BASIS, ['had' => $a->toResponseString(), 'receives' => $b->toResponseString()], self::BASIS_AR);
    }

    /**
     * The six measured figures, exactly as the finance screen reads them, and beside them what was
     * spent on expenses whose kind is not known, where there are any.
     *
     * @return array<string, Metric>
     */
    public function baseline(MetricContext $context): array
    {
        $unknown = $this->finance->unclassifiedExpenses($context);

        return [
            'revenue' => $this->finance->ledgerRevenue($context),
            'cost_of_sales' => $this->finance->costOfSales($context),
            'gross_profit' => $this->finance->grossProfit($context),
            'gross_margin_percent' => $this->finance->grossMarginPercent($context),
            'operating_expenses' => $this->finance->operatingExpenses($context),
            ...(($unknown->meta[ExpenseBasis::UNKNOWN] ?? 0) === 0 ? [] : [ExpenseBasis::AMOUNT => $unknown]),
            'net_profit' => $this->finance->netProfit($context),
        ];
    }

    /**
     * @param  array<string, Metric>  $baseline
     * @param  array<int, Assumption>  $assumptions
     * @return array<string, Metric>
     */
    private function scenario(array $baseline, array $assumptions): array
    {
        $factors = $this->factors($assumptions);
        $revenueFactor = $this->revenueFactor($factors);

        $costFactor = $factors[Lever::SALES_VOLUME]->multipliedBy($factors[Lever::PURCHASE_COST]);

        $revenue = $this->apply($baseline['revenue'], $revenueFactor);
        $cost = $this->apply($baseline['cost_of_sales'], $costFactor);
        $expenses = $this->apply($baseline['operating_expenses'], $factors[Lever::OPERATING_EXPENSES]);

        // The guards are the baseline's, not re-derived: a withheld baseline profit withholds the
        // simulated one even when revenue and cost are both in hand.
        $gross = $baseline['gross_profit']->isAvailable()
            ? $this->difference($revenue, $cost)
            : $this->withhold($baseline['gross_profit']);

        $margin = $baseline['gross_margin_percent']->isAvailable() || $baseline['gross_profit']->isAvailable()
            ? $this->margin($gross, $revenue)
            : $this->withhold($baseline['gross_margin_percent']);

        $unknown = self::ofUnknownKind($baseline);
        $net = $this->net($baseline['net_profit'], $gross, $revenue, $expenses, $unknown);

        return [
            'revenue' => $revenue,
            'cost_of_sales' => $cost,
            'gross_profit' => $gross,
            'gross_margin_percent' => $margin,
            'operating_expenses' => $expenses,
            ...($unknown === null ? [] : [ExpenseBasis::AMOUNT => $unknown]),
            'net_profit' => $net,
        ];
    }

    /**
     * What is left once every expense is taken, by the rule the measured figure keeps: income less all
     * expenses. A measured result without a gross profit is one of a period in which no cost of sales
     * was posted, so there is none to take a second time.
     */
    private function net(Metric $measured, Metric $gross, Metric $revenue, Metric $expenses, ?Metric $unknown = null): Metric
    {
        if (! $measured->isAvailable()) {
            return $this->withhold($measured);
        }

        $left = $gross->isAvailable()
            ? $this->difference($gross, $expenses)
            : self::asSureAs($this->difference($revenue, $expenses), $measured);

        return $unknown === null ? $left : $this->difference($left, $unknown);
    }

    /**
     * What was spent on expenses of no known kind, where the measured figures hold it.
     *
     * @param  array<string, Metric>  $figures
     */
    private static function ofUnknownKind(array $figures): ?Metric
    {
        return $figures[ExpenseBasis::AMOUNT] ?? null;
    }

    /**
     * A simulated figure, no surer than what it was worked out from.
     *
     * What every simulated figure says of itself is on this one already, so only the rest is added.
     */
    private static function asSureAs(Metric $simulated, Metric ...$parts): Metric
    {
        foreach ($parts as $part) {
            $also = trim(str_replace(self::BASIS, '', (string) $part->basis));

            if ($part->isEstimated() && $also !== '') {
                $simulated = $simulated->doubted($also, trim(str_replace(self::BASIS_AR, '', (string) ($part->basisAr ?? $part->basis))));
            }
        }

        return $simulated;
    }

    /**
     * Every modelled lever's factor, defaulting to one where nothing was supposed.
     *
     * @param  array<int, Assumption>  $assumptions
     * @return array<string, BigDecimal>
     */
    private function factors(array $assumptions): array
    {
        $factors = array_fill_keys(Lever::MODELLED, BigDecimal::one());

        foreach ($assumptions as $assumption) {
            if (array_key_exists($assumption->lever, $factors)) {
                $factors[$assumption->lever] = $assumption->factor();
            }
        }

        return $factors;
    }

    /** @param  array<string, BigDecimal>  $factors */
    private function revenueFactor(array $factors): BigDecimal
    {
        return $factors[Lever::SELLING_PRICE]
            ->multipliedBy($factors[Lever::DISCOUNT])
            ->multipliedBy($factors[Lever::SALES_VOLUME]);
    }

    /**
     * What the law would take from the profit, before and after, and what would be left.
     *
     * The charge is not worked out here. Which rate applies is a question of law, answered from
     * approved rules by whoever passed the closure in; this carries the answer through the profit.
     *
     * @param  array<string, Metric>  $baseline
     * @param  array<string, Metric>  $scenario
     * @param  Closure(Metric): array{tax: Metric, trace: list<array<string, mixed>>}  $chargedOn
     * @return array<string, mixed>
     */
    private function statutoryTax(array $baseline, array $scenario, Closure $chargedOn): array
    {
        $before = $chargedOn($baseline['net_profit']);
        $after = $chargedOn($scenario['net_profit']);
        $leftBefore = $this->difference($baseline['net_profit'], $before['tax']);
        $leftAfter = $this->difference($scenario['net_profit'], $after['tax']);

        $moved = $this->impact(['tax' => $before['tax'], 'left' => $leftBefore], ['tax' => $after['tax'], 'left' => $leftAfter]);

        return [
            'baseline' => $before['tax'],
            'scenario' => $after['tax'],
            ...$moved['tax'],
            'net_profit_after_tax' => ['baseline' => $leftBefore, 'scenario' => $leftAfter, ...$moved['left']],
            'baseline_trace' => $before['trace'],
            'trace' => $after['trace'],
            'note' => 'Worked out on the profit in the books. A tax return adjusts that profit, and those adjustments are not here.',
            'note_ar' => 'محسوبة على الربح الظاهر في الدفاتر. والإقرار الضريبي يعدّل هذا الربح، وتلك التعديلات ليست هنا.',
        ];
    }

    /** One measured figure under one factor. */
    private function apply(Metric $base, BigDecimal $factor): Metric
    {
        $money = $base->money();

        if (! $base->isAvailable() || $money === null) {
            return $this->withhold($base);
        }

        return self::asSureAs(Metric::estimated(
            $money->multipliedBy($factor),
            self::BASIS,
            ['factor' => (string) $factor, 'measured' => $money->toResponseString()],
            self::BASIS_AR,
        ), $base);
    }

    /** Left minus right, withheld the moment either side is. */
    private function difference(Metric $left, Metric $right): Metric
    {
        $a = $left->money();
        $b = $right->money();

        if (! $left->isAvailable() || $a === null) {
            return $this->withhold($left);
        }

        if (! $right->isAvailable() || $b === null) {
            return $this->withhold($right);
        }

        return self::asSureAs(Metric::estimated($a->minus($b), self::BASIS, [
            'minuend' => $a->toResponseString(),
            'subtrahend' => $b->toResponseString(),
        ], self::BASIS_AR), $left, $right);
    }

    /**
     * Gross margin under the scenario, by the same formula the measured one uses.
     *
     * With no simulated revenue there is no margin to express, exactly as there is none when a
     * period sold nothing: a margin of 0% would read as selling at cost.
     */
    private function margin(Metric $gross, Metric $revenue): Metric
    {
        $grossMoney = $gross->money();
        $revenueMoney = $revenue->money();

        if (! $gross->isAvailable() || $grossMoney === null) {
            return $this->withhold($gross);
        }

        if (! $revenue->isAvailable() || $revenueMoney === null) {
            return $this->withhold($revenue);
        }

        if (($none = self::withoutIncome($revenueMoney)) !== null) {
            return $none;
        }

        $percent = $grossMoney->amount
            ->multipliedBy(100)
            ->dividedBy($revenueMoney->amount, 2, RoundingMode::HalfUp);

        return self::asSureAs(Metric::estimated($percent, self::BASIS, ['unit' => 'percent'], self::BASIS_AR), $gross, $revenue);
    }

    /**
     * Why nothing can be divided by this revenue, or null where it can.
     *
     * A period of reversals has a negative one, and a negative profit over it reads as a healthy
     * share. The measured margin is withheld there, and a scenario knows no more than it.
     */
    private static function withoutIncome(Money $revenue): ?Metric
    {
        return match (true) {
            $revenue->isZero() => Metric::unavailable(Unavailable::NO_ACTIVITY, 'No revenue under this scenario.', detailAr: 'لا إيراد وفق هذا الافتراض.'),
            $revenue->isNegative() => Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Net revenue is negative in this period, so a margin percentage would not mean what it appears to mean.',
                detailAr: 'صافي الإيراد في هذه الفترة سالب، فلو حُسبت نسبة الهامش لدلّت على غير ما يبدو منها.',
            ),
            default => null,
        };
    }

    /**
     * What each figure moved by, and by what share of itself.
     *
     * @param  array<string, Metric>  $baseline
     * @param  array<string, Metric>  $scenario
     * @return array<string, array<string, Metric>>
     */
    private function impact(array $baseline, array $scenario): array
    {
        $impact = [];

        foreach ($baseline as $key => $measured) {
            $simulated = $scenario[$key];

            if (! $measured->isAvailable()) {
                $impact[$key] = ['change' => $this->withhold($measured), 'change_percent' => $this->withhold($measured)];

                continue;
            }

            if (! $simulated->isAvailable()) {
                $impact[$key] = ['change' => $this->withhold($simulated), 'change_percent' => $this->withhold($simulated)];

                continue;
            }

            $impact[$key] = $key === 'gross_margin_percent'
                ? $this->percentagePointImpact($measured, $simulated)
                : $this->moneyImpact($measured, $simulated);
        }

        return $impact;
    }

    /** @return array<string, Metric> */
    private function moneyImpact(Metric $measured, Metric $simulated): array
    {
        $from = $measured->money();
        $to = $simulated->money();

        if ($from === null || $to === null) {
            return [
                'change' => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
                'change_percent' => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
            ];
        }

        $change = $to->minus($from);

        return [
            'change' => Metric::estimated($change, self::BASIS, [
                'from' => $from->toResponseString(),
                'to' => $to->toResponseString(),
            ], self::BASIS_AR),
            'change_percent' => $from->isZero()
                // Nought to something is not a percentage rise; it is a start. The money says it.
                ? Metric::unavailable(Unavailable::NO_ACTIVITY, 'The measured figure is zero, so a percentage change says nothing.', detailAr: 'الرقم المقيس صفر، فلا معنى لنسبة التغيّر.')
                : Metric::estimated(
                    $change->amount
                        ->multipliedBy(100)
                        ->dividedBy($from->amount->abs(), 2, RoundingMode::HalfUp),
                    self::BASIS,
                    ['unit' => 'percent'],
                    self::BASIS_AR,
                ),
        ];
    }

    /**
     * A margin that goes from 20% to 22% has moved two percentage points, not two per cent.
     *
     * @return array<string, Metric>
     */
    private function percentagePointImpact(Metric $measured, Metric $simulated): array
    {
        $from = $measured->value;
        $to = $simulated->value;

        if (! $from instanceof BigDecimal || ! $to instanceof BigDecimal) {
            return [
                'change' => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
                'change_percent' => Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
            ];
        }

        return [
            'change' => Metric::estimated(
                $to->minus($from)->toScale(2, RoundingMode::HalfUp),
                self::BASIS,
                ['unit' => 'percentage_points', 'from' => (string) $from, 'to' => (string) $to],
                self::BASIS_AR,
            ),
            'change_percent' => Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'A margin moves in percentage points; a percentage change of a percentage reads as neither.',
                [],
                'يتغيّر الهامش بالنقاط المئوية، والنسبة المئوية لتغيّر نسبة مئوية لا تعبّر عن أيّ منهما.',
            ),
        ];
    }

    /**
     * §36 asks for cash flow impact, and the honest answer has no date in it.
     *
     * A supposed sale writes no invoice, so there is no due date to put it on and nothing for the
     * cash flow forecast to schedule. What can be said is the size of the eventual effect: once
     * every supposed sale is collected and every supposed cost is paid, the cash the period
     * produces moves by the change in net profit. That is a magnitude, not a schedule, and it is
     * labelled as one.
     *
     * The two assumptions that genuinely move cash — when customers pay and when suppliers are
     * paid — change the dates and not the amounts, which is why they are §35's work and not this
     * module's. {@see Lever::CUSTOMER_PAYMENT_DELAY}
     *
     * @return array<string, mixed>
     */
    private function cash(Metric $change): array
    {
        return [
            'eventual_cash_change' => $change->isAvailable()
                ? $this->withBasis(
                    $change,
                    'Undated: the cash this period would eventually produce, once every simulated sale is collected and every simulated cost is paid. It is the change in net profit, not a dated forecast.',
                    'بلا تاريخ: النقد الذي ستنتجه هذه المدة في النهاية، متى حُصّل كل بيع محاكى وسُدّدت كل تكلفة محاكاة. وهو تغيّر صافي الربح لا توقّع مؤرَّخ.',
                )
                : $this->withhold($change),
            'is_dated' => false,
            'why' => 'A simulated sale produces no invoice, so there is no due date to schedule it on. For dated cash, use the cash flow forecast: its expected basis and its optimistic and conservative scenarios are measured from this company\'s own settled invoices.',
            'why_ar' => 'البيع المحاكى لا ينتج فاتورة، فلا تاريخ استحقاق يُجدول عليه. وللنقد المؤرَّخ استخدم توقّع التدفق النقدي: فأساسه المتوقَّع وسيناريوهاه المتفائل والمتحفّظ مقاسة من فواتير الشركة المسدَّدة.',
        ];
    }

    /**
     * The revenue at which this scenario covers its costs.
     *
     * Break-even divides fixed costs by the contribution margin, and this chain has only one
     * sensible reading of each: operating expenses are the fixed costs and cost of sales is wholly
     * variable with revenue. Both halves of that are approximations — rent and commission sit in
     * the same operating expenses, and some cost of sales is a fixed purchase — so the figure is
     * published with the assumption written beside it rather than on its own.
     *
     * It is worked out from the amounts, expenses x revenue / gross profit, and never from the margin
     * a reader is shown, which is rounded. Where no cost of sales was posted every unit of revenue
     * goes towards the expenses, and the figure is as sure as the result of that period is.
     *
     * Where the simulated margin is nought or negative there is no break-even revenue at all: every
     * further sale widens the loss. That is said, not withheld silently.
     *
     * @param  array<string, Metric>  $scenario
     * @return array<string, mixed>
     */
    private function breakEven(array $scenario): array
    {
        $unknown = self::ofUnknownKind($scenario);
        // What is of no known kind has to be earned as well, and the figure is doubted for it already.
        $expenses = $unknown === null ? $scenario['operating_expenses'] : $this->joined($scenario['operating_expenses'], $unknown);
        $revenue = $scenario['revenue'];
        $isCosted = $scenario['gross_profit']->isAvailable() || ! $scenario['net_profit']->isAvailable();
        $contribution = $isCosted ? $scenario['gross_profit'] : $revenue;

        $assumes = $isCosted
            ? 'Assumes cost of sales moves with revenue and operating expenses do not.'
            : 'No cost of what was sold is posted in this period, so all of the revenue is taken to cover the operating expenses, which are assumed not to move with it.';
        $assumesAr = $isCosted
            ? 'يفترض أن تكلفة المبيعات تتحرّك مع الإيراد وأن المصروفات التشغيلية لا تتحرّك.'
            : 'لم تُرحَّل في هذه الفترة تكلفة لما بيع، فالإيراد كله محسوب لتغطية المصروفات التشغيلية، ويُفترض أنها لا تتحرّك معه.';

        $without = fn (Metric $why): array => [
            'revenue' => $this->withhold($why),
            'distance' => $this->withhold($why),
            'assumes' => $assumes,
            'assumes_ar' => $assumesAr,
        ];

        foreach ([$contribution, $expenses, $revenue] as $needed) {
            if (! $needed->isAvailable()) {
                return $without($needed);
            }
        }

        $contributionMoney = $contribution->money();
        $expenseMoney = $expenses->money();
        $revenueMoney = $revenue->money();

        if ($contributionMoney === null || $expenseMoney === null || $revenueMoney === null) {
            return $without(Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE));
        }

        if (($none = self::withoutIncome($revenueMoney)) !== null) {
            return $without($none);
        }

        if (! $contributionMoney->isPositive()) {
            return $without(Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'At this margin no amount of revenue covers the operating expenses: every further sale adds to the loss.',
                detailAr: 'عند هذا الهامش لا يغطي أي إيراد المصروفاتِ التشغيلية: فكل بيع إضافي يزيد الخسارة.',
            ));
        }

        $needed = Money::of(
            (string) $expenseMoney->amount
                ->multipliedBy($revenueMoney->amount)
                ->dividedBy($contributionMoney->amount, Money::SCALE, RoundingMode::HalfUp),
            $revenueMoney->currency,
        );
        $restsOn = [$contribution, $expenses, $revenue, ...($isCosted ? [] : [$scenario['net_profit']])];

        return [
            'revenue' => self::asSureAs(Metric::estimated($needed, self::BASIS.' '.$assumes, [
                'operating_expenses' => $scenario['operating_expenses']->money()?->toResponseString(),
                ...($unknown === null ? [] : [ExpenseBasis::AMOUNT => $unknown->money()?->toResponseString()]),
                'simulated_revenue' => $revenueMoney->toResponseString(),
                'contribution' => $contributionMoney->toResponseString(),
            ], self::BASIS_AR.' '.$assumesAr), ...$restsOn),
            'distance' => self::asSureAs(Metric::estimated($revenueMoney->minus($needed), self::BASIS, [
                'simulated_revenue' => $revenueMoney->toResponseString(),
                'break_even_revenue' => $needed->toResponseString(),
                'reading' => 'Positive is revenue above break-even; negative is the shortfall.',
            ], self::BASIS_AR), ...$restsOn),
            'assumes' => $assumes,
            'assumes_ar' => $assumesAr,
        ];
    }

    /**
     * How much the answer depends on each assumption.
     *
     * §36 asks for sensitivity ranges. For each assumption supplied, this moves that one lever to
     * either side of what was asked — holding every other lever where the owner put it — and
     * reports the net profit and revenue each time. An assumption whose row barely moves is one
     * the answer does not rest on; one whose row swings is where the owner should spend their
     * doubt.
     *
     * The step is half the requested change, or five percentage points, whichever is wider. Half of
     * nothing is nothing, and a lever explicitly held at nought is exactly the one worth testing.
     *
     * @param  array<string, Metric>  $baseline
     * @param  array<int, Assumption>  $assumptions
     * @param  (Closure(Metric): array{tax: Metric, trace: list<array<string, mixed>>})|null  $chargedOn
     * @return array<int, array<string, mixed>>
     */
    private function sensitivity(array $baseline, array $assumptions, ?Closure $chargedOn = null): array
    {
        $rows = [];

        foreach ($assumptions as $index => $assumption) {
            if (! Lever::modelled($assumption->lever)) {
                $spec = Lever::catalogue()[$assumption->lever] ?? null;

                // Said rather than skipped: a row that is missing looks like a row that did not move.
                $rows[] = [
                    'lever' => $assumption->lever,
                    'label' => $spec['en'] ?? $assumption->lever,
                    'label_ar' => $spec['ar'] ?? $assumption->lever,
                    'step_percentage_points' => null,
                    'points' => [],
                    'reason' => 'No range is given for this assumption. '.($spec['reason'] ?? 'This platform does not know it.'),
                    'reason_ar' => 'لا يُعطى مدى لهذا الافتراض. '.($spec['reason_ar'] ?? 'لا تعرفه هذه المنصّة.'),
                ];

                continue;
            }

            $asked = BigDecimal::of($assumption->changePercent);
            $step = $asked->abs()->dividedBy(2, 2, RoundingMode::HalfUp);
            $step = $step->isLessThan(5) ? BigDecimal::of('5.00') : $step;

            $points = [];
            $beyond = 0;

            foreach ([$asked->minus($step), $asked, $asked->plus($step)] as $value) {
                if ($value->abs()->isGreaterThan(Lever::LIMIT)) {
                    $beyond++;

                    continue;
                }

                $swapped = $assumptions;
                $swapped[$index] = $assumption->at($value);
                $scenario = $this->scenario($baseline, $swapped);

                $points[] = [
                    'change_percent' => (string) $value,
                    'is_the_assumption' => $value->isEqualTo($asked),
                    'revenue' => $scenario['revenue'],
                    'net_profit' => $scenario['net_profit'],
                    ...$this->afterTax($scenario['net_profit'], $chargedOn),
                ];
            }

            $rows[] = [
                'lever' => $assumption->lever,
                'label' => Lever::catalogue()[$assumption->lever]['en'],
                'label_ar' => Lever::catalogue()[$assumption->lever]['ar'],
                'step_percentage_points' => (string) $step,
                'points' => $points,
                ...($beyond === 0 ? [] : [
                    'reason' => 'A point beyond '.Lever::LIMIT.'% is not shown, because a change that large is not one this model describes.',
                    'reason_ar' => 'لا تُعرض نقطة تتجاوز '.Lever::LIMIT.'%، لأن تغيّراً بهذا الحجم لا يصفه هذا النموذج.',
                ]),
            ];
        }

        return $rows;
    }

    /**
     * @param  (Closure(Metric): array{tax: Metric, trace: list<array<string, mixed>>})|null  $chargedOn
     * @return array<string, Metric>
     */
    private function afterTax(Metric $profit, ?Closure $chargedOn): array
    {
        if ($chargedOn === null) {
            return [];
        }

        $tax = $chargedOn($profit)['tax'];

        return ['statutory_tax' => $tax, 'net_profit_after_tax' => $this->difference($profit, $tax)];
    }

    /**
     * What this simulation cannot see, said every time rather than once in a manual.
     *
     * @param  array<string, Metric>  $baseline
     * @param  array<int, Assumption>  $assumptions
     * @return array<int, array<string, mixed>>
     */
    private function warnings(array $baseline, array $assumptions): array
    {
        $warnings = [[
            'code' => 'these_figures_are_simulated',
            'severity' => 'info',
            'message' => 'Every figure in the scenario column is supposed, not recorded. Nothing here is an accounting figure, nothing here is written to Odoo, and no historical record has changed.',
            'message_ar' => 'كل رقم في عمود السيناريو مفترَض لا مسجَّل. لا شيء هنا رقم محاسبي، ولا يُكتب شيء منه إلى أودو، ولم يتغيّر أي سجل تاريخي.',
        ]];

        $levers = array_map(static fn (Assumption $a): string => $a->lever, $assumptions);

        if (in_array(Lever::OPERATING_EXPENSES, $levers, true) || in_array(Lever::SALES_VOLUME, $levers, true)) {
            $warnings[] = [
                'code' => 'operating_expenses_are_moved_as_one_block',
                'severity' => 'warning',
                'message' => 'Operating expenses are moved as a single block. Rent does not rise with sales and commission does, and this chain cannot tell them apart, so a volume assumption leaves every expense where it was and an expense assumption moves them all together.',
                'message_ar' => 'تُحرَّك المصروفات التشغيلية ككتلة واحدة. فالإيجار لا يرتفع مع المبيعات والعمولة ترتفع، وهذه السلسلة لا تفرّق بينهما: لذا يترك افتراض الحجم كل مصروف مكانه، ويحرّك افتراض المصروفات جميعها معاً.',
            ];
        }

        if (in_array(Lever::SALES_VOLUME, $levers, true)) {
            $warnings[] = [
                'code' => 'volume_assumes_the_same_mix',
                'severity' => 'warning',
                'message' => 'A volume assumption scales the period\'s revenue and cost of sales by the same share, which supposes the mix of what sells does not change. Selling a tenth more of the cheapest line is not the same money as a tenth more of everything.',
                'message_ar' => 'افتراض الحجم يضرب إيراد المدة وتكلفة مبيعاتها بالنسبة نفسها، وهذا يفترض أن مزيج ما يُباع لا يتغيّر. وبيع عُشر إضافي من أرخص صنف ليس مال عُشر إضافي من كل شيء.',
            ];
        }

        if (self::ofUnknownKind($baseline) !== null) {
            $warnings[] = [
                'code' => 'some_expenses_are_of_a_kind_not_known',
                'severity' => 'warning',
                'figure' => ExpenseBasis::AMOUNT,
                'message' => 'The kind of some of this period\'s expenses is not known. No assumption moves them: they are taken off the result as they stand, although some may be the cost of what was sold and would move with the sales.',
                'message_ar' => 'صنف بعض مصروفات هذه المدة غير معروف. لا يحرّكها أي افتراض: تُطرح من النتيجة كما هي، وقد يكون بعضها تكلفة ما بيع فيتحرّك مع المبيعات.',
            ];
        }

        foreach (['revenue', 'cost_of_sales', 'gross_profit', 'operating_expenses', 'net_profit'] as $key) {
            if (! $baseline[$key]->isAvailable()) {
                $warnings[] = [
                    'code' => 'a_measured_figure_is_missing_so_its_scenario_is_too',
                    'severity' => 'warning',
                    'figure' => $key,
                    'reason' => $baseline[$key]->reason,
                    'message' => 'The measured '.str_replace('_', ' ', $key).' is not available, so nothing is simulated from it. A simulation cannot see further than the figures it starts from.',
                    'message_ar' => 'الرقم المقاس غير متاح، فلا يُحاكى منه شيء. والمحاكاة لا ترى أبعد من الأرقام التي تنطلق منها.',
                ];
            }
        }

        return $warnings;
    }

    /**
     * Re-state a simulated figure under a different basis sentence, in both languages.
     *
     * Both, because Arabic is this product's default language and not a translation layer: a figure
     * whose English basis says one thing and whose Arabic basis says another is worse than one with
     * no basis at all, since only half the readers can see the discrepancy.
     */
    private function withBasis(Metric $metric, string $basis, string $basisAr): Metric
    {
        $value = $metric->value;

        if ($value === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        return Metric::estimated($value, $basis, $metric->meta, $basisAr);
    }

    /** Carry a withheld figure's own reason forward, so the hole keeps its name. */
    private function withhold(Metric $metric): Metric
    {
        return $metric->isAvailable() ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, meta: $metric->meta) : $metric;
    }
}
