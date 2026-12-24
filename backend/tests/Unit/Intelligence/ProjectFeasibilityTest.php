<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Intelligence\Feasibility\ProjectFigures;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Domain\Money\CurrencyConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Whether a project pays, by examples worked out on paper. Every amount is invented.
 *
 * Month 0 is the day of the start, month n the n-th month after it. Lines in another currency stand in
 * `ProjectCurrenciesTest`, which needs the table of rates.
 */
class ProjectFeasibilityTest extends TestCase
{
    /** 1,000 out at the start and 400 back in each of four months. */
    private const EVEN = [
        ['key' => 'machine', 'kind' => 'outlay', 'basis' => 'quoted', 'amounts' => [0 => '1000'], 'useful_life_months' => 4],
        ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'from' => 1, 'to' => 4, 'amount' => '400'],
    ];

    #[Test]
    public function an_even_series_is_back_in_two_and_a_half_months(): void
    {
        $base = $this->work(4, self::EVEN)->base();

        // 4 x 400 - 1,000. After two months 200 is still out, and the third brings 400: half of it.
        $this->assertSame('600.00', $base->netCash->decimal());
        $this->assertSame('2.50', $base->payback->decimal());
        $this->assertSame(3, $base->payback->meta['number']);
        $this->assertSame('2027-03-01', $base->payback->meta['month']);
        $this->assertSame('-1000.00', $base->lowestCash->decimal());
        $this->assertSame(0, $base->lowestCash->meta['number']);
        $this->assertSame('60.00', $base->returnOnInvestment->decimal());
        $this->assertSame(['-1000.00', '-600.00', '-200.00', '200.00', '600.00'], array_column($base->months, 'cash_so_far'));
    }

    #[Test]
    public function every_figure_of_a_plan_is_an_estimate_and_says_what_it_rests_on(): void
    {
        foreach ($this->work(4, self::EVEN)->base()->figures() as $name => $figure) {
            if ($figure->isAvailable()) {
                $this->assertSame(Metric::ESTIMATED, $figure->state, $name);
                $this->assertStringContainsString('quoted: 1, assumed: 1', (string) $figure->basis, $name);
                $this->assertStringContainsString('بعرض سعر: 1، مفترض: 1', (string) $figure->basisAr, $name);
            }
        }
    }

    #[Test]
    public function the_value_today_and_the_rate_of_return_are_those_of_the_textbook(): void
    {
        // Twelve months at 12% a year divide by exactly 1.12: 1,120 is worth 1,000. Twenty-four by 1.2544.
        $year = [
            ['key' => 'out', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [0 => '1000']],
            ['key' => 'in', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [12 => '1120']],
        ];
        $base = $this->work(12, $year, ['discount_rate' => ['percent' => '12', 'source' => 'the bank']])->base();

        $this->assertSame('0.00', $base->npv->decimal());
        $this->assertSame('12.00', $base->irr->decimal());
        $this->assertSame('the bank', $base->npv->meta['discount_rate']['source']);

        $twoYears = [$year[0], ['key' => 'in', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [24 => '1505.28']]];
        $base = $this->work(24, $twoYears, ['discount_rate' => ['percent' => '12', 'source' => 'the bank']])->base();

        // 1,505.28 / 1.2544 = 1,200. Its rate: the root of 1.50528, less one, is 22.69%.
        $this->assertSame('200.00', $base->npv->decimal());
        $this->assertSame('22.69', $base->irr->decimal());
    }

    #[Test]
    public function a_loss_never_pays_back_and_its_rate_is_below_nought(): void
    {
        $base = $this->work(12, [
            ['key' => 'out', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [0 => '1000']],
            ['key' => 'in', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [12 => '750']],
        ])->base();

        $this->assertSame('-250.00', $base->netCash->decimal());
        $this->assertSame('-25.00', $base->returnOnInvestment->decimal());
        $this->assertSame('-25.00', $base->irr->decimal());
        $this->assertFalse($base->payback->isAvailable());
        $this->assertSame('never_within_the_plan', $base->payback->meta['why']);
        $this->assertSame('250.00', $base->payback->meta['short_by']);
    }

    #[Test]
    public function money_that_only_goes_out_has_no_rate_of_return(): void
    {
        $base = $this->work(3, [
            ['key' => 'out', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [0 => '1000']],
            ['key' => 'rent', 'kind' => 'fixed_cost', 'basis' => 'assumed', 'from' => 1, 'to' => 3, 'amount' => '10'],
        ])->base();

        $this->assertSame('one_direction', $base->irr->meta['why']);
        $this->assertSame('no_sales', $base->breakEvenMonth->meta['why']);
        $this->assertSame('no_sales', $base->contributionMargin->meta['why']);
    }

    #[Test]
    public function two_changes_of_sign_give_both_rates_and_trust_neither(): void
    {
        // -1,000 x 1.1 x 1.2 = -1,320 and 1.1 + 1.2 = 2.3: worth nothing at 10% and at 20%, and at no other rate.
        $base = $this->work(24, [
            ['key' => 'out', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [0 => '1000']],
            ['key' => 'in', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [12 => '2300']],
            ['key' => 'clearing', 'kind' => 'fixed_cost', 'basis' => 'assumed', 'amounts' => [24 => '1320']],
        ])->base();

        $this->assertSame(['10.00', '20.00'], $base->irr->meta['rates']);
        $this->assertSame(2, $base->irr->meta['sign_changes']);
        $this->assertStringContainsString('changes direction more than once', (string) $base->irr->basis);
        $this->assertStringContainsString('أكثر من مرة', (string) $base->irr->basisAr);
    }

    #[Test]
    public function two_changes_of_sign_may_leave_no_rate_at_all(): void
    {
        // 1,000 - 1,000/x + 1,000/x²: its discriminant is below nought.
        $base = $this->work(24, [
            ['key' => 'in', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [0 => '1000']],
            ['key' => 'cost', 'kind' => 'fixed_cost', 'basis' => 'assumed', 'amounts' => [12 => '1000']],
            ['key' => 'more', 'kind' => 'residual', 'basis' => 'assumed', 'amounts' => [24 => '1000']],
        ])->base();

        $this->assertSame('no_rate_within_reason', $base->irr->meta['why']);
        $this->assertSame(2, $base->irr->meta['sign_changes']);
    }

    #[Test]
    public function money_that_comes_first_is_a_cost_of_money_and_says_so(): void
    {
        $base = $this->work(12, [
            ['key' => 'deposit', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [0 => '1000']],
            ['key' => 'work', 'kind' => 'variable_cost', 'basis' => 'assumed', 'amounts' => [12 => '1050']],
        ])->base();

        $this->assertSame('5.00', $base->irr->decimal());
        $this->assertStringContainsString('what the money costs', (string) $base->irr->basis);
        $this->assertSame('nothing_put_in', $base->returnOnInvestment->meta['why']);
    }

    #[Test]
    public function profit_and_cash_are_two_lines_and_what_stands_between_them_adds_up(): void
    {
        // Sold on two months of credit, stock tied up at the start and given back at the end, a machine that
        // wears out over ten months and is sold for 100 in the sixth.
        $base = $this->work(6, [
            ['key' => 'machine', 'kind' => 'outlay', 'basis' => 'quoted', 'amounts' => [0 => '1000'], 'useful_life_months' => 10],
            ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'from' => 1, 'to' => 6, 'amount' => '500', 'cash_after_months' => 2],
            ['key' => 'goods', 'kind' => 'variable_cost', 'basis' => 'assumed', 'from' => 1, 'to' => 6, 'amount' => '200'],
            ['key' => 'rent', 'kind' => 'fixed_cost', 'basis' => 'verified', 'from' => 1, 'to' => 6, 'amount' => '50'],
            ['key' => 'stock', 'kind' => 'working_capital', 'basis' => 'assumed', 'amounts' => [0 => '300', 1 => '0', 2 => '0', 3 => '0', 4 => '0', 5 => '0', 6 => '-300']],
            ['key' => 'sold', 'kind' => 'residual', 'basis' => 'assumed', 'amounts' => [6 => '100']],
        ])->base();

        $this->assertSame('1800.00', $base->contribution->decimal());        // 6 x (500 - 200)
        $this->assertSame('60.00', $base->contributionMargin->decimal());    // 300 of 500
        $this->assertSame('1500.00', $base->resultBeforeWriteOff->decimal()); // less 6 x 50
        $this->assertSame('600.00', $base->writtenOff->decimal());           // six tenths of 1,000
        $this->assertSame('1000.00', $base->profit->decimal());              // 1,500 - 600 + 100
        // In: four of six sales (2,000) and 100. Out: 1,000, 1,200, 300. The stock comes back.
        $this->assertSame('-400.00', $base->netCash->decimal());
        $this->assertSame('1000.00', $base->paidAfterThePlan->decimal());    // the sales of months 5 and 6
        $this->assertSame('0.00', $base->workingCapital->decimal());
        // -1,300 at the start, then 250 out in each of two months without a payment.
        $this->assertSame('-1800.00', $base->lowestCash->decimal());
        $this->assertSame(2, $base->lowestCash->meta['number']);
        // On the machine and the 300 that were tied up beside it: -400 of 1,300.
        $this->assertSame('-30.77', $base->returnOnInvestment->decimal());

        $bridge = array_map(static fn (Metric $part) => $part->decimal(), $base->fromProfitToCash());
        $this->assertSame(
            ['profit' => '1000.00', 'written_off' => '600.00', 'outlay' => '-1000.00', 'working_capital' => '0.00', 'paid_after_the_plan' => '-1000.00'],
            $bridge,
        );
        $this->assertSame(-400, array_sum(array_map(intval(...), $bridge)));
    }

    #[Test]
    public function an_outlay_wears_out_to_the_last_unit_and_only_within_its_life(): void
    {
        $base = $this->work(5, [
            ['key' => 'tool', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [0 => '100'], 'useful_life_months' => 3],
            ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'from' => 1, 'to' => 5, 'amount' => '40'],
        ])->base();

        // A third of a hundred does not come out even, and nothing is left over.
        $this->assertSame('100.00', $base->writtenOff->decimal());
        $this->assertSame(['0.00', '33.33', '33.33', '33.33', '0.00', '0.00'], array_column($base->months, 'written_off'));
        $this->assertSame('100.00', $base->profit->decimal());
    }

    #[Test]
    public function the_months_break_even_when_the_sales_cover_the_fixed_costs_and_go_on_to(): void
    {
        $base = $this->work(5, [
            ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [1 => '100', 2 => '300', 3 => '150', 4 => '300', 5 => '400']],
            ['key' => 'goods', 'kind' => 'variable_cost', 'basis' => 'assumed', 'amounts' => [1 => '50', 2 => '150', 3 => '75', 4 => '150', 5 => '200']],
            ['key' => 'rent', 'kind' => 'fixed_cost', 'basis' => 'assumed', 'from' => 1, 'to' => 5, 'amount' => '100'],
        ])->base();

        // Month 2 covers its 100 and month 3 does not: it is month 4 that holds.
        $this->assertSame('4', $base->breakEvenMonth->decimal());
        $this->assertSame('2027-04-01', $base->breakEvenMonth->meta['month']);
        // Half of every sale is left: 500 of fixed costs need 1,000 of sales.
        $this->assertSame('1000.00', $base->breakEvenRevenue->decimal());
    }

    #[Test]
    public function sales_that_never_cover_the_costs_have_no_break_even(): void
    {
        $base = $this->work(2, [
            ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'from' => 1, 'to' => 2, 'amount' => '100'],
            ['key' => 'goods', 'kind' => 'variable_cost', 'basis' => 'assumed', 'from' => 1, 'to' => 2, 'amount' => '120'],
        ])->base();

        $this->assertSame('never_covers_its_costs', $base->breakEvenMonth->meta['why']);
        $this->assertSame('each_sale_loses', $base->breakEvenRevenue->meta['why']);
        $this->assertSame('-20.00', $base->contributionMargin->decimal());
    }

    #[Test]
    public function a_second_outlay_puts_the_payback_where_the_money_is_back_for_good(): void
    {
        // -100, +100, 0 | -80 in month 3 | +40, +40, +40: back in month 1, out again, back in month 5.
        $base = $this->work(6, [
            ['key' => 'first', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [0 => '100']],
            ['key' => 'second', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [3 => '80']],
            ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [1 => '100', 2 => '0', 3 => '0', 4 => '40', 5 => '40', 6 => '40']],
        ])->base();

        $this->assertSame('5.00', $base->payback->decimal());
        $this->assertSame(1, $base->payback->meta['first_back_in']);
    }

    #[Test]
    public function a_month_without_an_amount_is_unknown_and_takes_its_sums_with_it(): void
    {
        $base = $this->work(4, [
            self::EVEN[0],
            ['key' => 'sales', 'name' => 'Shop', 'kind' => 'revenue', 'basis' => 'assumed', 'amounts' => [1 => '400', 2 => null, 4 => '400']],
            ['key' => 'rent', 'kind' => 'fixed_cost', 'basis' => 'assumed', 'from' => 1, 'to' => 4, 'amount' => '10'],
        ])->base();

        foreach ([$base->revenue, $base->netCash, $base->payback, $base->irr, $base->lowestCash, $base->profit, $base->breakEvenMonth] as $figure) {
            $this->assertSame(Metric::UNAVAILABLE, $figure->state);
            $this->assertSame(Unavailable::NOBODY_RECORDED_IT, $figure->reason);
            $this->assertSame('The plan has no amount for: Shop (month 2, 3).', $figure->explained()['en']);
            $this->assertSame('لا يوجد مبلغ في الخطة لـ: Shop (الشهر 2، 3).', $figure->explained()['ar']);
        }

        // What does not rest on it stands.
        $this->assertSame('40.00', $base->fixedCost->decimal());
        $this->assertSame('1000.00', $base->outlay->decimal());
        // The cash that has come together is known until the first gap and never again after it.
        $this->assertSame(['-1000.00', '-610.00', null, null, null], array_column($base->months, 'cash_so_far'));
        $this->assertSame([], $base->months[4]['unknown']);
        $this->assertSame([['line' => 'sales', 'why' => 'no_amount']], $base->months[2]['unknown']);
    }

    #[Test]
    public function what_nobody_gave_is_missing_with_its_reason_and_never_taken_for_granted(): void
    {
        $figures = $this->work(4, [
            ['key' => 'machine', 'name' => 'Press', 'kind' => 'outlay', 'basis' => 'quoted', 'amounts' => [0 => '1000']],
            self::EVEN[1],
        ]);

        $this->assertSame('no_rate_given', $figures->base()->npv->meta['why']);
        $this->assertSame(Unavailable::NOBODY_RECORDED_IT, $figures->base()->npv->reason);
        // Without the months it serves the outlay is no cost yet, and there is no profit.
        $this->assertSame('no_life', $figures->base()->profit->meta['why']);
        $this->assertStringContainsString('Press', $figures->base()->profit->explained()['en']);
        $this->assertSame('1600.00', $figures->base()->resultBeforeWriteOff->decimal());
        $this->assertNull($figures->best());
        $this->assertNull($figures->worst());
    }

    #[Test]
    public function the_cases_are_what_somebody_described(): void
    {
        $figures = $this->work(4, self::EVEN, ['cases' => [
            'best' => ['changes' => ['revenue' => '25']],
            'worst' => ['changes' => ['revenue' => '-10', 'outlay' => '20'], 'sales_later_months' => 1, 'why' => 'the permit is late'],
        ]]);

        $this->assertSame('1000.00', $figures->best()?->netCash->decimal());   // 4 x 500 - 1,000
        $this->assertSame('-120.00', $figures->worst()?->netCash->decimal());  // 3 x 360 - 1,200
        $this->assertSame('0.00', $figures->worst()?->paidAfterThePlan->decimal());
        $this->assertTrue($figures->casesAreInOrder());

        $turned = $this->work(4, self::EVEN, ['cases' => ['best' => ['changes' => ['revenue' => '-5']]]]);
        $this->assertFalse($turned->casesAreInOrder());
        $this->assertNull($this->work(4, self::EVEN)->casesAreInOrder());
    }

    #[Test]
    public function the_sensitivity_says_how_far_a_line_may_move_before_nothing_is_left(): void
    {
        $figures = $this->work(4, [
            ...self::EVEN,
            ['key' => 'goods', 'kind' => 'variable_cost', 'basis' => 'assumed', 'from' => 1, 'to' => 4, 'amount' => '100'],
        ]);
        $levers = array_column($figures->sensitivity, null, 'lever');

        // Net: 1,600 - 400 - 1,000 = 200.
        $this->assertSame(['price', 'volume', 'variable_cost', 'outlay'], array_keys($levers));
        $this->assertSame('-12.5', $levers['price']['net_cash_is_nought_at']->decimal());   // 200 of 1,600
        $this->assertSame('-16.7', $levers['volume']['net_cash_is_nought_at']->decimal());  // 200 of 1,200
        $this->assertSame('50.0', $levers['variable_cost']['net_cash_is_nought_at']->decimal());
        $this->assertSame('20.0', $levers['outlay']['net_cash_is_nought_at']->decimal());
        $this->assertSame(
            ['-120.00', '40.00', '360.00', '520.00'],
            array_map(static fn (array $step) => $step['net_cash']->decimal(), $levers['price']['steps']),
        );
        $this->assertFalse($levers['price']['npv_is_nought_at']->isAvailable());
    }

    #[Test]
    public function a_change_somebody_stated_is_applied_and_none_is_added(): void
    {
        $base = $this->work(4, [
            ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'from' => 1, 'to' => 4, 'amount' => '100', 'change_percent' => '10', 'change_every' => 2],
        ])->base();

        $this->assertSame(['0.00', '100.00', '100.00', '110.00', '110.00'], array_column($base->months, 'revenue'));
    }

    #[Test]
    public function a_plan_read_back_from_what_was_kept_is_the_same_plan(): void
    {
        $plan = $this->plan(4, self::EVEN, [
            'discount_rate' => ['percent' => '8.5', 'source' => 'the bank', 'on' => '2026-11-30'], 'rates_on' => '2026-12-01',
            'cases' => ['worst' => ['changes' => ['revenue' => '-10', 'outlay' => '5']]],
        ]);
        $kept = json_decode((string) json_encode($plan), true);
        $this->assertSame($plan->digest(), ProjectPlan::of($kept)->digest());

        $kept['lines'][1]['amounts']['4'] = '400.01';
        $this->assertNotSame($plan->digest(), ProjectPlan::of($kept)->digest());
    }

    #[Test]
    public function ten_years_by_month_are_worked_out_exactly(): void
    {
        // 120 months of 100 for 12,000 bring exactly nothing: the rate is nought and the last month pays it back.
        $base = $this->work(120, [
            ['key' => 'out', 'kind' => 'outlay', 'basis' => 'assumed', 'amounts' => [0 => '12000'], 'useful_life_months' => 120],
            ['key' => 'in', 'kind' => 'revenue', 'basis' => 'assumed', 'from' => 1, 'to' => 120, 'amount' => '100'],
        ])->base();

        $this->assertSame('0.00', $base->irr->decimal());
        $this->assertSame('120.00', $base->payback->decimal());
        $this->assertSame('0.00', $base->profit->decimal());
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function refused(): array
    {
        $line = ['key' => 'a', 'kind' => 'revenue', 'basis' => 'assumed', 'currency' => 'AED', 'amounts' => [1 => '1']];

        return [
            'no way of knowing it' => ['lines.0.basis', ['lines' => [[...$line, 'basis' => 'sure']]]],
            'an amount as a float' => ['lines.0.amounts.1', ['lines' => [[...$line, 'amounts' => [1 => 1.5]]]]],
            'sales below nought' => ['lines.0.amounts.1', ['lines' => [[...$line, 'amounts' => [1 => '-1']]]]],
            'a line after the end' => ['lines.0.amounts', ['lines' => [[...$line, 'amounts' => [9 => '1']]]]],
            'the same key twice' => ['lines.1.key', ['lines' => [$line, $line]]],
            'no line' => ['lines', ['lines' => []]],
            'a rate without a source' => ['discount_rate.source', ['lines' => [$line], 'discount_rate' => ['percent' => '8', 'source' => ' ']]],
            'a case without a change' => ['cases.worst', ['lines' => [$line], 'cases' => ['worst' => ['why' => 'x']]]],
            'too many months' => ['months', ['lines' => [$line], 'months' => 361]],
        ];
    }

    /** @param array<string, mixed> $given */
    #[Test]
    #[DataProvider('refused')]
    public function a_plan_that_cannot_be_worked_out_names_the_field(string $field, array $given): void
    {
        try {
            ProjectPlan::of(['currency' => 'AED', 'starts_on' => '2027-01', 'months' => 4, ...$given]);
            $this->fail('It was taken.');
        } catch (InvalidProjectPlan $refused) {
            $this->assertSame($field, $refused->field);
            $this->assertNotSame($refused->getMessage(), $refused->arabic);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $more
     */
    private function plan(int $months, array $lines, array $more = []): ProjectPlan
    {
        return ProjectPlan::of([
            'currency' => 'AED', 'starts_on' => '2027-01', 'months' => $months,
            'lines' => array_map(static fn (array $line) => ['currency' => 'AED', ...$line], $lines), ...$more,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $more
     */
    private function work(int $months, array $lines, array $more = []): ProjectFigures
    {
        return (new ProjectEngine(CurrencyConverter::make()))->work($this->plan($months, $lines, $more));
    }
}
