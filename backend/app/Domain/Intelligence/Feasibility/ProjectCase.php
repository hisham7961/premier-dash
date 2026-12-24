<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * One case of a plan, worked out: its months and its figures.
 *
 * Every figure is an estimate, because the months of a plan have not happened, and says what it rests on.
 * How each is defined:
 *
 * - **contribution**: sales less what varies with them.
 * - **result before write-off**: contribution less fixed costs. **profit**: that, less the outlay as it wears
 *   out, less what had not worn out of whatever is sold, and with what is got for it.
 * - **net cash**: everything in less everything out, within the months of the plan.
 * - **lowest cash**: the least that has come together at the end of any month, from nought. It is what the
 *   project needs from somewhere else.
 * - **break-even month**: the first month from which the contribution covers the fixed costs and goes on to.
 * - **payback**: months until the cash that has come together is no longer below nought and stays so; within
 *   the last month the money is taken to come evenly.
 * - **return on investment**: net cash in per cent of the outlay and the most that was tied up beside it.
 * - **NPV** and **IRR**: {@see RateOfReturn}.
 *
 * Whatever is worked out from the cash of the plan says how much of it moves only after the last month.
 */
final class ProjectCase implements JsonSerializable
{
    /**
     * @param  list<array<string, mixed>>  $months
     */
    private function __construct(
        public readonly PlanCase $case,
        public readonly array $months,
        public readonly Metric $revenue,
        public readonly Metric $variableCost,
        public readonly Metric $contribution,
        public readonly Metric $contributionMargin,
        public readonly Metric $fixedCost,
        public readonly Metric $resultBeforeWriteOff,
        public readonly Metric $writtenOff,
        /** What had not worn out of an outlay when it was sold. */
        public readonly Metric $leftWithTheSale,
        public readonly Metric $profit,
        public readonly Metric $outlay,
        public readonly Metric $workingCapital,
        public readonly Metric $residual,
        public readonly Metric $netCash,
        /** What was earned or owed within the plan and is paid only after it. */
        public readonly Metric $paidAfterThePlan,
        public readonly Metric $lowestCash,
        public readonly Metric $breakEvenMonth,
        public readonly Metric $breakEvenRevenue,
        public readonly Metric $payback,
        public readonly Metric $returnOnInvestment,
        public readonly Metric $npv,
        public readonly Metric $irr,
    ) {}

    /**
     * @param  array<string, array<string, MonthlyAmounts>>  $ledger
     * @param  bool  $whole  False leaves out the months and the rate of return, which a step of the sensitivity does not tell.
     */
    public static function of(ProjectPlan $plan, PlanCase $case, array $ledger, bool $whole = true): self
    {
        $last = $plan->months;
        $said = AmountBasis::said($plan->lines);
        $side = static function (string $which, string $kind) use ($ledger, $case): MonthlyAmounts {
            $later = in_array($kind, [LineKind::REVENUE, LineKind::VARIABLE_COST], true) ? $case->salesLater : 0;

            return $ledger[$which][$kind]->times($case->factor($kind))->later($later, PHP_INT_MAX);
        };
        $owed = $cash = [];

        foreach (LineKind::ALL as $kind) {
            $owed[$kind] = $side('owed', $kind)->within($last);
            // What a delay pushes out of the plan altogether is not "paid after it": it was never earned in it.
            $cash[$kind] = $side('cash', $kind)->within($last);
        }

        $worn = $side('worn', LineKind::OUTLAY)->within($last);
        $left = $side('left', LineKind::OUTLAY)->within($last);
        $contribution = $owed[LineKind::REVENUE]->minus($owed[LineKind::VARIABLE_COST]);
        $result = $contribution->minus($owed[LineKind::FIXED_COST]);
        $profit = $result->minus($worn)->minus($left)->plus($owed[LineKind::RESIDUAL]);
        $moves = new MonthlyAmounts;
        $accrued = new MonthlyAmounts;

        foreach (LineKind::ALL as $kind) {
            $moves = LineKind::bringsIn($kind) ? $moves->plus($cash[$kind]) : $moves->minus($cash[$kind]);
            $accrued = LineKind::bringsIn($kind) ? $accrued->plus($owed[$kind]) : $accrued->minus($owed[$kind]);
        }

        $sofar = $moves->running($last);
        $estimated = static fn (Money|BigDecimal|int $value, array $meta = []): Metric => Metric::estimated($value, $said['en'], $meta, $said['ar']);
        $sum = static fn (MonthlyAmounts $of): Metric => $of->isComplete()
            ? $estimated(Money::of($of->total(), $plan->currency))
            : PlanWords::unknown($plan, $of->unknown());
        $flows = [];

        for ($month = 0; $month <= $last; $month++) {
            $flows[$month] = $moves->known($month);
        }

        $after = $sum($accrued->minus($moves));
        $within = static fn (Metric $figure): Metric => PlanWords::within($figure, $after);
        $unknownCash = $moves->isComplete() ? null : PlanWords::unknown($plan, $moves->unknown());

        return new self(
            $case,
            ! $whole ? [] : self::months($plan, $owed, $worn, $left, $contribution, $result, $profit, $moves, $sofar),
            $sum($owed[LineKind::REVENUE]), $sum($owed[LineKind::VARIABLE_COST]), $sum($contribution),
            self::margin($owed[LineKind::REVENUE], $contribution, $sum($contribution), $estimated),
            $sum($owed[LineKind::FIXED_COST]), $sum($result), $sum($worn), $sum($left), $sum($profit),
            $sum($owed[LineKind::OUTLAY]), $sum($owed[LineKind::WORKING_CAPITAL]), $sum($owed[LineKind::RESIDUAL]),
            $within($sum($moves)), $after,
            $unknownCash ?? $within(self::lowest($plan, $sofar, $estimated)),
            self::breakEvenMonth($plan, $owed[LineKind::REVENUE], $result, $estimated),
            self::breakEvenRevenue($plan, $owed, $contribution, $result, $estimated),
            $unknownCash ?? $within(self::paybackOf($plan, $moves, $sofar, $estimated)),
            $unknownCash ?? $within(self::returnOf($cash, $moves, $last, $estimated)),
            $unknownCash ?? $within(self::presentValue($plan, $flows, $estimated)),
            $whole ? ($unknownCash ?? $within(self::rateOf($flows, $estimated))) : PlanWords::missing('no_rate_within_reason'),
        );
    }

    /**
     * What stands between the profit and the cash of the plan. They add up to the net cash.
     *
     * @return array<string, Metric>
     */
    public function fromProfitToCash(): array
    {
        return [
            'profit' => $this->profit,
            'written_off' => $this->writtenOff,
            'left_with_the_sale' => $this->leftWithTheSale,
            'outlay' => self::turned($this->outlay),
            'working_capital' => self::turned($this->workingCapital),
            'paid_after_the_plan' => self::turned($this->paidAfterThePlan),
        ];
    }

    /** @return array<string, Metric> */
    public function figures(): array
    {
        return [
            'revenue' => $this->revenue, 'variable_cost' => $this->variableCost, 'contribution' => $this->contribution,
            'contribution_margin' => $this->contributionMargin, 'fixed_cost' => $this->fixedCost,
            'result_before_write_off' => $this->resultBeforeWriteOff, 'written_off' => $this->writtenOff,
            'left_with_the_sale' => $this->leftWithTheSale, 'profit' => $this->profit, 'outlay' => $this->outlay, 'working_capital' => $this->workingCapital,
            'residual' => $this->residual, 'net_cash' => $this->netCash, 'paid_after_the_plan' => $this->paidAfterThePlan,
            'lowest_cash' => $this->lowestCash, 'break_even_month' => $this->breakEvenMonth,
            'break_even_revenue' => $this->breakEvenRevenue, 'payback_months' => $this->payback,
            'roi' => $this->returnOnInvestment, 'npv' => $this->npv, 'irr' => $this->irr,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'case' => $this->case, 'figures' => $this->figures(),
            'from_profit_to_cash' => $this->fromProfitToCash(), 'months' => $this->months,
        ];
    }

    /**
     * The months as they are drawn: an amount, or null with the lines that are missing in it.
     *
     * @param  array<string, MonthlyAmounts>  $owed
     * @return list<array<string, mixed>>
     */
    private static function months(
        ProjectPlan $plan, array $owed, MonthlyAmounts $worn, MonthlyAmounts $left, MonthlyAmounts $contribution, MonthlyAmounts $result,
        MonthlyAmounts $profit, MonthlyAmounts $moves, MonthlyAmounts $sofar,
    ): array {
        $places = CurrencyPrecision::for($plan->currency);
        $rows = [];
        $columns = [
            ...$owed, 'contribution' => $contribution, 'result_before_write_off' => $result, 'written_off' => $worn,
            'left_with_the_sale' => $left, 'profit' => $profit, 'cash' => $moves, 'cash_so_far' => $sofar,
        ];

        for ($month = 0; $month <= $plan->months; $month++) {
            $row = ['number' => $month, 'month' => $plan->monthOf($month)];
            $unknown = [];

            foreach ($columns as $name => $amounts) {
                $row[$name] = $amounts->isKnown($month)
                    ? (string) $amounts->known($month)->toScale($places, RoundingMode::HalfUp)
                    : null;
                $unknown += $name === 'cash_so_far' ? [] : ($amounts->unknown()[$month] ?? []);
            }

            $rows[] = [...$row, 'unknown' => $unknown === [] ? [] : array_map(
                static fn (string $line, string $why) => ['line' => $line, 'why' => $why], array_keys($unknown), $unknown,
            )];
        }

        return $rows;
    }

    private static function margin(MonthlyAmounts $revenue, MonthlyAmounts $contribution, Metric $sum, \Closure $estimated): Metric
    {
        if (! $sum->isAvailable()) {
            return Metric::missingAs($sum, $sum->meta);
        }

        return $revenue->total()->isZero()
            ? PlanWords::missing('no_sales')
            : $estimated(self::percent($contribution->total(), $revenue->total()));
    }

    private static function lowest(ProjectPlan $plan, MonthlyAmounts $sofar, \Closure $estimated): Metric
    {
        $lowest = BigDecimal::zero();
        $in = null;

        for ($month = 0; $month <= $plan->months; $month++) {
            if ($sofar->known($month)->isLessThan($lowest)) {
                [$lowest, $in] = [$sofar->known($month), $month];
            }
        }

        return $estimated(Money::of($lowest, $plan->currency), ['number' => $in, 'month' => $in === null ? null : $plan->monthOf($in)]);
    }

    private static function breakEvenMonth(ProjectPlan $plan, MonthlyAmounts $revenue, MonthlyAmounts $result, \Closure $estimated): Metric
    {
        if (! $result->isComplete()) {
            return PlanWords::unknown($plan, $result->unknown());
        }

        if ($revenue->total()->isZero()) {
            return PlanWords::missing('no_sales');
        }

        $from = null;

        for ($month = $plan->months; $month >= 0 && ! $result->known($month)->isNegative(); $month--) {
            $from = $month;
        }

        // Quiet months before the first sale cover nothing.
        while ($from !== null && $from <= $plan->months && $revenue->known($from)->isZero()) {
            $from++;
        }

        return $from === null || $from > $plan->months
            ? PlanWords::missing('never_covers_its_costs')
            : $estimated($from, ['number' => $from, 'month' => $plan->monthOf($from)]);
    }

    /** @param array<string, MonthlyAmounts> $owed */
    private static function breakEvenRevenue(
        ProjectPlan $plan, array $owed, MonthlyAmounts $contribution, MonthlyAmounts $result, \Closure $estimated,
    ): Metric {
        if (! $result->isComplete()) {
            return PlanWords::unknown($plan, $result->unknown());
        }

        $revenue = $owed[LineKind::REVENUE]->total();

        return match (true) {
            $revenue->isZero() => PlanWords::missing('no_sales'),
            ! $contribution->total()->isPositive() => PlanWords::missing('each_sale_loses'),
            default => $estimated(Money::of(
                $owed[LineKind::FIXED_COST]->total()->multipliedBy($revenue)
                    ->dividedBy($contribution->total(), Money::SCALE, RoundingMode::HalfUp),
                $plan->currency,
            )),
        };
    }

    private static function paybackOf(ProjectPlan $plan, MonthlyAmounts $moves, MonthlyAmounts $sofar, \Closure $estimated): Metric
    {
        $back = $first = $in = null;
        $before = BigDecimal::zero();

        for ($month = 0; $month <= $plan->months; $month++) {
            $now = $sofar->known($month);

            if ($before->isNegative() && ! $now->isNegative()) {
                // How far into the month: what was still out, over what came in.
                $back = BigDecimal::of($month - 1)
                    ->plus($before->negated()->dividedBy($moves->known($month), 2, RoundingMode::HalfUp));
                $in = $month;
                $first ??= $month;
            }

            $before = $now;
        }

        if ($before->isNegative()) {
            return PlanWords::missing('never_within_the_plan', [
                'short_by' => Money::of($before->negated(), $plan->currency)->toResponseString(), 'first_back_in' => $first,
            ]);
        }

        if ($back === null) {
            return PlanWords::missing('nothing_was_out');
        }

        // Back once and out again: a later outlay. The month it was back for the first time is told beside it.
        return $estimated($back, ['number' => $in, 'month' => $plan->monthOf($in), 'first_back_in' => $first]);
    }

    /** @param array<string, MonthlyAmounts> $cash */
    private static function returnOf(array $cash, MonthlyAmounts $moves, int $last, \Closure $estimated): Metric
    {
        $tied = $cash[LineKind::WORKING_CAPITAL]->running($last);
        $most = BigDecimal::zero();

        for ($month = 0; $month <= $last; $month++) {
            $most = BigDecimal::max($most, $tied->known($month));
        }

        $put = $cash[LineKind::OUTLAY]->total()->plus($most);

        return $put->isZero()
            ? PlanWords::missing('nothing_put_in')
            : $estimated(self::percent($moves->total(), $put));
    }

    /** @param array<int, BigDecimal> $flows */
    private static function presentValue(ProjectPlan $plan, array $flows, \Closure $estimated): Metric
    {
        if ($plan->discountRate === null) {
            return PlanWords::missing('no_rate_given');
        }

        $factor = RateOfReturn::monthlyFactor($plan->discountRate->yearly());

        return $estimated(
            Money::of(RateOfReturn::presentValue($flows, $factor), $plan->currency),
            ['discount_rate' => $plan->discountRate->jsonSerialize()],
        );
    }

    /** @param array<int, BigDecimal> $flows */
    private static function rateOf(array $flows, \Closure $estimated): Metric
    {
        $changes = RateOfReturn::signChanges($flows);

        if ($changes === 0) {
            return PlanWords::missing('one_direction');
        }

        $rates = RateOfReturn::rates($flows);
        $meta = ['sign_changes' => $changes, 'precision' => '0.01', 'rates' => array_map(strval(...), $rates)];

        if ($rates === []) {
            return PlanWords::missing('no_rate_within_reason', $meta);
        }

        // Of several, the one nearest to nothing: the others are told beside it, and none of them is the answer.
        usort($rates, static fn (BigDecimal $a, BigDecimal $b) => $a->abs()->compareTo($b->abs()));
        $rate = $estimated($rates[0], $meta);

        if ($changes > 1) {
            return $rate->doubted(
                'The money of this plan changes direction more than once, so several rates can be right and this one decides nothing.',
                'يتغير اتجاه المال في هذه الخطة أكثر من مرة، فقد يصح أكثر من معدل، ولا يُبنى القرار على هذا المعدل.',
            );
        }

        $first = array_values(array_filter($flows, static fn (BigDecimal $flow) => ! $flow->isZero()))[0];

        return $first->isPositive()
            ? $rate->doubted(
                'The money comes in before it goes out, so this is what the money costs and not what it earns.',
                'يدخل المال قبل أن يخرج، فهذا المعدل هو كلفة المال وليس عائده.',
            )
            : $rate;
    }

    private static function percent(BigDecimal $of, BigDecimal $whole): BigDecimal
    {
        return $of->multipliedBy(100)->dividedBy($whole, 2, RoundingMode::HalfUp);
    }

    private static function turned(Metric $figure): Metric
    {
        $amount = $figure->money();

        return $amount === null ? $figure : PlanWords::restingOn($figure, $amount->negated());
    }
}
