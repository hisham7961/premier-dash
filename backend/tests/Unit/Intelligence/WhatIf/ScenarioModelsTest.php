<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence\WhatIf;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Economics\UnitEconomics;
use App\Domain\Intelligence\Supply\CostOfTheWay;
use App\Domain\Intelligence\Supply\WayCost;
use App\Domain\Intelligence\Supply\WayLine;
use App\Domain\Intelligence\Technology\ModelledMonth;
use App\Domain\Intelligence\WhatIf\Models\Checked;
use App\Domain\Intelligence\WhatIf\Models\MarketingBudget;
use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Intelligence\WhatIf\Models\Outcome;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Domain\Intelligence\WhatIf\Models\Supposed;
use App\Domain\Intelligence\WhatIf\Models\Tried;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Money\Money;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Each model against a table worked out by hand. */
final class ScenarioModelsTest extends TestCase
{
    #[Test]
    public function fifty_thousand_at_a_return_of_four_and_a_margin_of_45_leave_forty_thousand(): void
    {
        $told = self::worked('marketing_budget', ['margin' => '45', 'weeks' => 4, 'beside' => 0, 'order_value' => 200, 'new_share' => 50], ['all' => ['spend' => 50000, 'return' => 4]]);

        self::told(['sales' => '200000.00', 'before_ads' => '90000.00', 'after_ads' => '40000.00', 'break_even_return' => '2.222', 'return_in_all' => '4.000', 'orders' => '1000.0', 'cost_per_order' => '50.00', 'cost_per_new' => '100.00'], $told->lines, 'marketing_budget');
        self::assertSame('2.222222222222', $told->lines['break_even_return']->told(12));
        self::assertSame(['return_is_assumed'], array_column($told->limits, 'key'));

        // The engine that tells the same of what happened says the same.
        $sales = UnitEconomics::salesAt(self::money('50000'), Metric::ok(4));
        self::assertSame('40000.00', UnitEconomics::afterAdvertising($sales, Metric::ok(45), self::money('50000'))->decimal());
    }

    #[Test]
    public function where_the_past_showed_it_twice_the_money_brings_less_than_twice_the_sales(): void
    {
        $whole = ['margin' => 45, 'weeks' => 4, 'beside' => 0];
        $curve = ['return' => null, 'top' => 1000, 'half' => 500, 'seen_most' => 600];
        $one = self::worked('marketing_budget', $whole, ['a' => ['spend' => 2000, ...$curve]]);
        $two = self::worked('marketing_budget', $whole, ['a' => ['spend' => 4000, ...$curve]]);

        self::told(['sales' => '2000.00', 'next_brings' => '0.500', 'return' => '1.000', 'left' => '-1100.00'], $one->parts['a'], 'marketing_budget', true);
        self::told(['sales' => '2666.67'], $two->parts['a'], 'marketing_budget', true);
        self::assertSame(['below_break_even'], array_column($one->limits, 'key'));
        self::assertSame(['beyond_what_was_seen', 'below_break_even'], array_column($two->limits, 'key'));
    }

    #[Test]
    public function a_slope_that_was_learned_is_no_assumption_and_ends_where_the_weeks_end(): void
    {
        $whole = ['margin' => 45, 'weeks' => 4, 'beside' => 0];
        $values = ['spend' => 40000, 'return' => 4, 'seen_most' => 12000];
        $learned = (new Supposed(Supposed::plain($whole)->whole, ['a' => [...Supposed::plain([], ['a' => $values])->parts['a'], 'is_learned' => true]]))->asItStands();
        $far = $learned->with('spend', '500000', 'a');
        $limits = static fn (Supposed $in): array => array_column((new MarketingBudget)->run($in)->limits, 'key');

        // 10,000 a week were seen, 125,000 never were; and one nobody learned anything of says both.
        self::assertSame([], $limits($learned));
        self::assertSame(['beyond_what_was_seen'], $limits($far));
        self::assertSame(['return_is_assumed', 'beyond_what_was_seen'], array_column(self::worked('marketing_budget', $whole, ['a' => [...$values, 'spend' => 500000]])->limits, 'key'));

        // Whoever says another return assumes it.
        $told = Checked::of(new MarketingBudget, $learned, ['parts' => [['key' => 'a', 'values' => ['return' => '6']]]]);
        self::assertSame(['return_is_assumed'], $limits($told->middle));
        self::assertSame([], $limits(Checked::of(new MarketingBudget, $learned, ['parts' => [['key' => 'a', 'values' => ['spend' => '44000']]]])->middle));
    }

    #[Test]
    public function the_stock_serves_what_is_sold_anyway_too(): void
    {
        // 4,000 over advertising and 4 weeks of 1,500 beside it are 100 orders of 100.
        $of = static fn (int $stock): array => self::worked('marketing_budget', ['margin' => 45, 'weeks' => 4, 'beside' => 0, 'anyway' => 1500, 'order_value' => 100, 'stock_orders' => $stock], ['a' => ['spend' => 1000, 'return' => 4]])->limits;

        self::assertSame(['return_is_assumed'], array_column($of(100), 'key'));
        self::assertSame(['return_is_assumed', 'more_than_stock'], array_column($of(99), 'key'));
        self::assertSame('100', $of(99)[1]['with']['orders']->told(0));
    }

    #[Test]
    public function an_outer_case_is_asked_the_same_as_the_middle_one(): void
    {
        $read = static fn (array $of): array => array_map(static fn (string $one): array => Supposed::value($one, Supposed::READ, $one), $of);
        $sale = new Supposed($read(['price' => '100', 'pieces' => '1000', 'piece_cost' => '50']));
        $why = static fn (string $model, Supposed $told, array $asked): array => array_map(static fn (array $one): array => [$one['why'], $one['case']], Checked::of(ScenarioModels::find($model), $told, $asked)->problems);

        self::assertSame([['demand_not_said', 'hopeful']], $why('commerce', $sale, ['hopeful' => ['whole' => ['price' => '300']]]));
        self::assertSame([], $why('commerce', $sale, ['hopeful' => ['whole' => ['price' => '300', 'demand' => '-60']]]));
        // A reduction is another price, also where no record ever knew of one.
        self::assertSame([['demand_not_said', null]], $why('commerce', $sale, ['whole' => ['reduction' => '15']]));
        self::assertSame([], $why('commerce', $sale, ['whole' => ['reduction' => '0']]));
        // What was said of the demand at 120 says nothing of the demand at 300.
        self::assertSame([['demand_not_said', 'careful']], $why('commerce', $sale, ['whole' => ['price' => '120', 'demand' => '-5'], 'careful' => ['whole' => ['price' => '300']], 'hopeful' => ['whole' => ['piece_cost' => '40']]]));

        $plans = new Supposed($read(['fixed' => '4000']), ['p' => ['name' => 'p', 'values' => $read(['subscribers' => '1000', 'price' => '29', 'cost_each' => '8'])]]);
        self::assertSame([['whole_months', 'careful']], $why('saas', $plans, ['careful' => ['whole' => ['months' => '1.5']]]));
        // Nor is a tenth more of a month tried to see what moves the result.
        $moves = Tried::of(ScenarioModels::find('saas'), Checked::of(ScenarioModels::find('saas'), $plans, ['whole' => ['months' => '3']])->middle, [], 'result_in_all')->sensitivity;
        self::assertSame(['price', 'subscribers', 'cost_each', 'fixed'], array_column($moves, 'lever'));
    }

    #[Test]
    public function money_nobody_told_to_be_restricted_or_free_is_told_as_that(): void
    {
        $in = Supposed::plain(['days' => 30], ['a' => [...self::cash(), 'opening' => 1000, 'operations' => 0, 'receipts' => 0]]);
        $limits = static fn (string $by): array => array_column(ScenarioModels::find('treasury')->run($in->with('restricted', '0', 'a', $by))->limits, 'key');

        self::assertSame([['restricted_not_told'], [], []], array_map($limits, [Supposed::USUAL, Supposed::READ, Supposed::SAID]));
    }

    #[Test]
    public function what_a_stock_or_a_purse_does_not_carry_is_told_and_not_left_out(): void
    {
        $told = self::worked('marketing_budget', ['margin' => 45, 'weeks' => 4, 'beside' => 500, 'order_value' => 100, 'stock_orders' => 300, 'cash' => 10000], ['a' => ['spend' => 10000, 'return' => 4]]);

        self::assertSame(['return_is_assumed', 'more_than_stock', 'more_than_cash'], array_column($told->limits, 'key'));
        self::told(['orders' => '400.0', 'spend' => '10500.00', 'after_ads' => '7500.00'], $told->lines, 'marketing_budget');
    }

    #[Test]
    public function a_sale_with_costs_of_67_and_a_commission_of_15_breaks_even_at_78_82(): void
    {
        $told = self::worked('commerce', [...self::sale(), 'price' => 100, 'pieces' => 1, 'piece_cost' => 67, 'commission' => 15]);

        self::assertSame('78.8235', $told->lines['break_even']->told(4));
        self::told(['left' => '18.00', 'fees' => '15.00'], $told->lines, 'commerce');
        // Where the commission is of the price with 15% tax: 67 / (1 - 0.1725).
        self::assertSame('80.9668', self::worked('commerce', [...self::sale(), 'price' => 100, 'pieces' => 1, 'piece_cost' => 67, 'commission' => 15, 'tax' => 15])->lines['break_even']->told(4));
    }

    #[Test]
    public function a_hundred_pieces_of_which_ten_come_back_leave_1900_and_nothing_at_the_break_even(): void
    {
        $all = [...self::sale(), 'price' => 100, 'pieces' => 100, 'piece_cost' => 60, 'delivery' => 5, 'commission' => 10, 'returns' => 10, 'lost_on_return' => 20];
        $told = self::worked('commerce', $all);

        self::told(['sales' => '10000.00', 'refunds' => '1000.00', 'net' => '9000.00', 'goods' => '5400.00', 'lost' => '200.00', 'delivery' => '500.00', 'fees' => '1000.00', 'left' => '1900.00', 'margin' => '21.11', 'break_even' => '76.25', 'most_reduction' => '23.75'], $told->lines, 'commerce');
        self::told(['left' => '0.00'], self::worked('commerce', [...$all, 'price' => '76.25'])->lines, 'commerce');
        self::assertSame(['below_break_even_price'], array_column(self::worked('commerce', [...$all, 'reduction' => 30])->limits, 'key'));
    }

    #[Test]
    public function a_moved_price_wants_a_word_about_the_demand(): void
    {
        $model = ScenarioModels::find('commerce');
        $read = static fn (string $value): array => Supposed::value($value, Supposed::READ);
        $told = new Supposed(['price' => $read('100'), 'pieces' => $read('100'), 'piece_cost' => $read('60')]);

        self::assertSame([], Checked::of($model, $told, [])->problems);
        self::assertSame(['demand_not_said'], array_column(Checked::of($model, $told, ['whole' => ['price' => '90']])->problems, 'why'));
        $checked = Checked::of($model, $told, ['whole' => ['price' => '90', 'demand' => '0']]);
        self::assertSame([], $checked->problems);
        self::assertSame(['value' => '90', 'by' => 'said', 'was' => '100'], $checked->middle->whole['price']);
        self::assertSame(['demand_is_assumed'], array_column($model->run($checked->middle)->limits, 'key'));
    }

    #[Test]
    public function a_hundred_and_45_less_35_60_and_15_are_35(): void
    {
        $told = self::worked('treasury', ['days' => 90], ['a' => [...self::cash(), 'opening' => 100000, 'receipts' => 45000, 'operations' => 35000, 'suppliers' => 60000, 'other' => 15000]]);

        self::told(['ending' => '35000.00', 'lowest_usable' => '35000.00', 'short' => '0.00'], $told->lines, 'treasury');
        self::assertSame([], $told->limits);
    }

    #[Test]
    public function money_of_one_company_does_not_cover_what_another_is_short_of(): void
    {
        $told = self::worked('treasury', ['days' => 90], [
            'a' => [...self::cash(), 'opening' => 100, 'restricted' => 20, 'receipts' => 45, 'operations' => 35, 'to_others' => 5],
            'b' => [...self::cash(), 'opening' => 10, 'receipts' => 10, 'receipts_share' => 50, 'operations' => 24, 'from_others' => 4],
        ]);

        self::told(['ending' => '105.00', 'usable' => '85.00', 'short' => '0.00'], $told->parts['a'], 'treasury', true);
        self::told(['ending' => '-5.00', 'usable' => '-5.00', 'short' => '5.00'], $told->parts['b'], 'treasury', true);
        self::assertNull($told->lines['ending']->told(2));
        self::told(['lowest_usable' => '-5.00', 'short' => '5.00', 'between' => '5.00'], $told->lines, 'treasury');
        self::assertSame(['restricted_is_left_out', 'cash_short', 'between_needs_review', 'between_does_not_fit'], array_column($told->limits, 'key'));
    }

    #[Test]
    public function the_cheaper_way_is_told_with_what_the_empty_store_costs(): void
    {
        $told = self::worked('supply', ['a_day' => 10, 'on_hand' => 100, 'price' => 20, 'keeping' => 12, 'shelf_days' => 90], [
            'sea' => ['pieces' => 1000, 'piece_price' => 2, 'rate' => '3.75', 'shipping' => 1500, 'duty' => 5, 'other' => 125, 'days' => 40, 'days_late' => 5, 'terms_days' => 30],
            'air' => ['pieces' => 200, 'piece_price' => 2, 'rate' => '3.75', 'shipping' => 900, 'duty' => 5, 'other' => 0, 'days' => 5, 'days_late' => 0, 'terms_days' => 0],
        ]);

        self::told(['landed' => '9500.00', 'each' => '9.50', 'days_empty' => '35.0', 'missed' => '3675.00', 'keeping' => '156.16', 'left' => '10343.84', 'lasts' => '100.0', 'days_tied' => '65.0', 'left_a_day' => '76.62'], $told->parts['sea'], 'supply', true);
        self::told(['landed' => '2475.00', 'each' => '12.38', 'days_empty' => '0.0', 'left' => '1516.86', 'left_a_day' => '75.84'], $told->parts['air'], 'supply', true);
        // The 35 empty days are among the 135 the first is held against, so the 3,675 missed on them are not taken off as well.
        self::told(['best_a_day' => '76.62', 'lowest_each' => '9.50'], $told->lines, 'supply');
        self::assertSame([['store_runs_empty', 'sea'], ['expires_before_sold', 'sea'], ['rate_is_assumed', 'sea'], ['rate_is_assumed', 'air']], array_map(static fn (array $one): array => [$one['key'], $one['part']], $told->limits));

        $landed = CostOfTheWay::of([new WayLine('x', '1000', Money::of('7500', 'SAR'))], array_map(static fn (string $amount): WayCost => new WayCost($amount, 'freight', 'x', 'x', Money::of($amount, 'SAR'), false, false, 'quantity'), ['1500', '375', '125']), 'SAR', true);
        self::assertSame('9500.00', $landed->landed->decimal());
    }

    #[Test]
    public function a_thousand_at_29_leave_17000_and_191_carry_it(): void
    {
        $plan = ['one' => ['subscribers' => 1000, 'price' => 29, 'cost_each' => 8, 'use_each' => 0]];
        $told = self::worked('saas', ['fixed' => 4000, 'months' => 1, 'churn' => 0, 'new_each_month' => 0, 'use_price' => 0], $plan);

        self::told(['revenue' => '29000.00', 'costs' => '12000.00', 'result' => '17000.00', 'break_even' => '191.0', 'at_the_end' => '1000.0', 'result_in_all' => '17000.00'], $told->lines, 'saas');
        $engine = ModelledMonth::of(Metric::ok(1000), self::money('29'), self::money('8'), self::money('4000'));
        self::assertSame(['17000.00', '191'], [$engine->leaves->decimal(), $engine->breakEven->decimal()]);

        // 1,000, 950 and 905 of them: 2,855 months at 29 and at 21, less three times 4,000.
        self::told(['at_the_end' => '905.0', 'revenue_in_all' => '82795.00', 'result_in_all' => '47955.00'], self::worked('saas', ['fixed' => 4000, 'months' => 3, 'churn' => 10, 'new_each_month' => 50, 'use_price' => 0], $plan)->lines, 'saas');
        // Two plans, and 500 calls each at 0.01: 1,000 leave 16 and 500 leave 45.
        self::told(['revenue' => '54000.00', 'result' => '34500.00', 'break_even' => '156.0'], self::worked('saas', ['fixed' => 4000, 'months' => 1, 'churn' => 0, 'new_each_month' => 0, 'use_price' => '0.01'], [
            'one' => ['subscribers' => 1000, 'price' => 29, 'cost_each' => 8, 'use_each' => 500], 'two' => ['subscribers' => 500, 'price' => 50, 'cost_each' => 5, 'use_each' => 0],
        ])->lines, 'saas');
        self::assertSame('each_leaves_nothing', self::worked('saas', ['fixed' => 4000, 'months' => 1, 'churn' => 0, 'new_each_month' => 0, 'use_price' => 0], ['one' => ['subscribers' => 10, 'price' => 5, 'cost_each' => 8, 'use_each' => 0]])->lines['break_even']->lacks);
    }

    #[Test]
    public function more_work_than_hands_waits_and_says_how_many_are_needed(): void
    {
        $told = self::worked('operations', ['arriving' => 100, 'minutes' => 12, 'people' => 2, 'hours' => 8, 'again' => 25, 'days' => 10, 'waiting' => 0, 'hour_price' => 10, 'other_each' => 1, 'agreed_days' => 3]);

        self::told(['can_a_day' => '64.0', 'waiting_after' => '360.0', 'done' => '640.0', 'days_to_wait' => '5.6', 'people_needed' => '4.0', 'cost' => '2240.00', 'cost_each' => '3.50', 'used' => '156.25'], $told->lines, 'operations');
        self::assertSame(['more_than_can_be_done', 'later_than_agreed'], array_column($told->limits, 'key'));
    }

    #[Test]
    public function the_chain_of_a_group_counts_each_amount_once(): void
    {
        $a = ['spend' => 1000, 'return' => 4, 'other_sales' => 6000, 'order_value' => 100, 'goods' => 40, 'delivery' => 5, 'fees' => 3, 'returns' => 10, 'recurring' => 500, 'service_costs' => 200, 'fixed' => 2000, 'opening' => 5000, 'restricted' => 1000, 'owed_to_us' => 1500, 'we_owe' => 2500, 'comes_later' => 50, 'paid_later' => 25];
        $told = self::worked('group', ['days' => 30], ['a' => $a, 'b' => [...array_fill_keys(array_keys($a), 0), 'other_sales' => 800, 'order_value' => 10, 'stock_orders' => 50, 'goods' => 50, 'opening' => 100, 'fixed' => 400]]);

        self::told(['orders' => '100.0', 'sales' => '10000.00', 'returned' => '1000.00', 'goods' => '3600.00', 'parcels' => '110.0', 'delivery' => '550.00', 'fees' => '300.00', 'left' => '3550.00', 'result' => '1850.00', 'cash' => '2400.00', 'usable' => '1400.00'], $told->parts['a'], 'group', true);
        self::told(['orders' => '50.0', 'sales' => '500.00', 'left' => '250.00', 'result' => '-150.00', 'usable' => '-50.00'], $told->parts['b'], 'group', true);
        self::told(['result' => '1700.00', 'sales' => '10500.00', 'spend' => '1000.00', 'lowest_usable' => '-50.00'], $told->lines, 'group');
        self::assertSame(['stock_bounds_the_orders', 'cash_short', 'between_not_taken_out'], array_column($told->limits, 'key'));
    }

    #[Test]
    public function three_cases_say_what_differs_and_which_lever_moves_the_result_most(): void
    {
        $model = ScenarioModels::find('marketing_budget');
        $tried = Tried::of($model, Supposed::plain(['margin' => 45, 'weeks' => 4, 'beside' => 0], ['all' => ['spend' => 50000, 'return' => 4]]), ['careful' => [['lever' => 'return', 'part' => 'all', 'value' => '3']], 'hopeful' => []]);

        // A return of 3 was said, and 5% less margin is the usual: 150,000 at 42.75% less 50,000. The hopeful one keeps its 4 and has 47.25%.
        self::assertSame(['14125.00', '40000.00', '44500.00'], array_values(array_map(static fn (array $one): ?string => $one['out']->lines['after_ads']->told(2), $tried->cases)));
        self::assertSame([['margin', 'usual'], ['return', 'said']], array_map(static fn (array $one): array => [$one['lever'], $one['by']], $tried->differs));
        // A tenth of the margin or of the return moves 9,000 to each side, a tenth of the spend 4,000.
        self::assertSame(['margin' => '18000.000000', 'return' => '18000.000000', 'spend' => '8000.000000'], array_column($tried->sensitivity, 'moves', 'lever'));
    }

    #[Test]
    public function a_lever_outside_its_bounds_is_refused_with_them(): void
    {
        $problems = Checked::of(ScenarioModels::find('commerce'), new Supposed([]), ['whole' => ['returns' => '101', 'price' => 'ten', 'colour' => '1'], 'careful' => ['whole' => ['demand' => '-101']]])->problems;

        self::assertEqualsCanonicalizing([['out_of_bounds', 'returns', null, '100'], ['not_a_number', 'price', null, '100000000'], ['no_such_lever', 'colour', null, null], ['out_of_bounds', 'demand', 'careful', '500']],
            array_map(static fn (array $one): array => [$one['why'], $one['lever'], $one['case'], $one['most']], $problems));
    }

    #[Test]
    public function what_nobody_said_makes_the_result_unknown_and_never_nought(): void
    {
        $told = ScenarioModels::find('commerce')->run(Checked::of(ScenarioModels::find('commerce'), new Supposed([]), ['whole' => ['price' => '10', 'pieces' => '5']])->middle);

        self::assertNull($told->lines['left']->told(2));
        self::assertSame('piece_cost', $told->lines['left']->lacks);
        self::assertSame('50.00', $told->lines['sales']->told(2));
    }

    #[Test]
    public function the_same_levers_give_the_same_figures_to_the_digit_from_what_was_kept(): void
    {
        $in = Supposed::plain(['fixed' => '4000.123456', 'months' => 36, 'churn' => '3.33', 'new_each_month' => 7, 'use_price' => 0], ['a' => ['subscribers' => 977, 'price' => '28.99', 'cost_each' => '7.77', 'use_each' => 0]]);
        $model = ScenarioModels::find('saas');
        $of = static fn (Supposed $one): array => array_map(static fn (Number $line): ?string => $line->told(12), $model->run($one)->lines);

        self::assertSame($of($in), $of(Supposed::fromKept(json_decode((string) json_encode($in->toKept()), true))));
    }

    /** @return array<string, int> */
    private static function sale(): array
    {
        return array_fill_keys(['reduction', 'demand', 'delivery', 'commission', 'payment', 'payment_each', 'returns', 'lost_on_return', 'ads', 'fixed', 'tax'], 0);
    }

    /** @return array<string, int> */
    private static function cash(): array
    {
        return ['restricted' => 0, 'receipts_share' => 100, 'suppliers' => 0, 'debt_and_tax' => 0, 'other' => 0, 'funding' => 0, 'from_others' => 0, 'to_others' => 0, 'kept_least' => 0];
    }

    private static function worked(string $model, array $whole, array $parts = []): Outcome
    {
        return ScenarioModels::find($model)->run(Supposed::plain($whole, $parts));
    }

    /**
     * @param  array<string, string>  $wanted
     * @param  array<string, Number>  $lines
     */
    private static function told(array $wanted, array $lines, string $model, bool $isAPart = false): void
    {
        $its = ScenarioModels::find($model);
        $units = array_column(array_map(static fn ($one): array => ['key' => $one->key, 'unit' => $one->unit], $isAPart ? $its->linesOfAPart() : $its->lines()), 'unit', 'key');

        foreach ($wanted as $line => $value) {
            self::assertSame($value, $lines[$line]->told(Unit::places($units[$line], 2)), $line.($lines[$line]->lacks === null ? '' : ' lacks '.$lines[$line]->lacks));
        }
    }

    private static function money(string $amount): Metric
    {
        return Metric::ok(Money::of($amount, 'SAR'));
    }
}
