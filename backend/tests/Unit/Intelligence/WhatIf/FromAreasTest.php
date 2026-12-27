<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence\WhatIf;

use App\Domain\Intelligence\WhatIf\Models\FromAreas;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModels;
use App\Domain\Intelligence\WhatIf\Models\Supposed;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Scenarios of several areas in one chain: what two of them speak of is counted once. */
final class FromAreasTest extends TestCase
{
    #[Test]
    public function an_advertising_cost_that_two_areas_have_is_counted_once_and_told(): void
    {
        $told = FromAreas::of([
            self::area('marketing_budget', ['margin' => 40, 'weeks' => 4, 'beside' => 0, 'order_value' => 100], ['a' => ['spend' => 1000, 'return' => 4]]),
            self::area('commerce', self::selling(['ads' => 1200])),
        ]);
        $part = $told['parts']['c1'];

        // 4,000 of the 10,000 come over advertising, so 6,000 come anyway.
        self::assertSame(['1000', '4', '6000', '100', '10'], [$part['spend'], $part['return'], $part['other_sales'], $part['order_value'], $part['returns']]);
        self::assertSame([['spend', 'marketing_budget', 'commerce', false], ['order_value', 'marketing_budget', 'commerce', true], ['sales', 'commerce', 'marketing_budget', true]],
            array_map(static fn (array $one): array => [$one['lever'], $one['counted'], $one['other'], $one['agrees']], $told['twice']));

        // The chain comes to what selling came to by itself, with the advertising of the area that speaks for it: 1,900 + 1,200 - 1,000 - 1,200 of its own.
        $alone = ScenarioModels::find('commerce')->run(Supposed::plain(self::selling(['ads' => 1200])));
        $chain = ScenarioModels::find('group')->run(Supposed::plain(['days' => 30], ['c1' => [...array_fill_keys(['delivery', 'fees', 'recurring', 'service_costs', 'fixed', 'opening', 'restricted', 'owed_to_us', 'we_owe', 'comes_later', 'paid_later'], 0), ...$part]]));
        self::assertSame('700.00', $alone->lines['left']->told(2));
        self::assertSame('900.00', $chain->lines['result']->told(2));
        self::assertSame('10000.00', $chain->lines['sales']->told(2));
    }

    #[Test]
    public function more_over_advertising_than_all_that_is_sold_is_told_as_wrong(): void
    {
        $told = FromAreas::of([
            self::area('marketing_budget', ['margin' => 40, 'weeks' => 4, 'beside' => 0, 'order_value' => 100], ['a' => ['spend' => 5000, 'return' => 4]]),
            self::area('commerce', self::selling([])),
        ]);

        self::assertSame('0', $told['parts']['c1']['other_sales']);
        self::assertSame(['10000.000000', '20000.000000', false], [$told['twice'][2]['value'], $told['twice'][2]['said'], $told['twice'][2]['agrees']]);
    }

    #[Test]
    public function a_bill_of_a_supplier_is_in_what_the_treasury_pays_and_a_second_scenario_of_one_area_is_left_out(): void
    {
        $cash = ['opening' => 100, 'restricted' => 10, 'receipts' => 50, 'receipts_share' => 100, 'operations' => 20, 'suppliers' => 30, 'debt_and_tax' => 5, 'other' => 0, 'funding' => 0, 'from_others' => 0, 'to_others' => 0, 'kept_least' => 0];
        $told = FromAreas::of([
            self::area('treasury', ['days' => 30], ['c1' => $cash, 'c2' => $cash]),
            self::area('supply', ['a_day' => 1, 'on_hand' => 0, 'price' => 5, 'keeping' => 0], ['sea' => ['pieces' => 10, 'piece_price' => 2, 'rate' => 1, 'shipping' => 5, 'duty' => 0, 'other' => 0, 'days' => 0, 'days_late' => 0, 'terms_days' => 0]]),
            self::area('operations', ['arriving' => 1, 'minutes' => 60, 'people' => 1, 'hours' => 1, 'again' => 0, 'days' => 10, 'waiting' => 0, 'hour_price' => 2, 'other_each' => 0]),
            self::area('operations', ['arriving' => 1, 'minutes' => 60, 'people' => 1, 'hours' => 1, 'again' => 0, 'days' => 10, 'waiting' => 0, 'hour_price' => 3, 'other_each' => 0]),
        ]);

        self::assertSame(['opening' => '100', 'restricted' => '10', 'fixed' => '20', 'owed_to_us' => '50', 'we_owe' => '35'], $told['parts']['c1']);
        self::assertSame($told['parts']['c1'], $told['parts']['c2']);
        self::assertSame([['fixed', 'operations', '20.000000', true], ['we_owe', 'supply', '25.000000', false]], array_map(static fn (array $one): array => [$one['lever'], $one['other'], $one['said'], $one['agrees']], $told['twice']));
        self::assertSame([3], $told['left_out']);
    }

    #[Test]
    public function the_bills_of_the_services_are_in_the_costs_of_the_books_and_count_once(): void
    {
        $cash = ['opening' => 10000, 'restricted' => 0, 'receipts' => 0, 'receipts_share' => 100, 'operations' => 15000, 'suppliers' => 0, 'debt_and_tax' => 0, 'other' => 0, 'funding' => 0, 'from_others' => 0, 'to_others' => 0, 'kept_least' => 0];
        $books = self::area('treasury', ['days' => 30], ['c1' => $cash]);
        $plans = self::area('saas', ['fixed' => 4000, 'months' => 1, 'churn' => 0, 'new_each_month' => 0, 'use_price' => 0], ['p' => ['subscribers' => 1000, 'price' => 29, 'cost_each' => 8, 'use_each' => 0]]);
        $told = FromAreas::of([$plans, $books]);

        // 8,000 and 4,000 of the services are among the 15,000 of the books: 29,000 less 15,000 are left, and not 2,000.
        self::assertSame(['12000', '3000'], [$told['parts']['c1']['service_costs'], $told['parts']['c1']['fixed']]);
        self::assertSame([['service_costs', '12000.000000', '15000.000000', '12000.000000', true]], array_map(static fn (array $one): array => [$one['lever'], $one['value'], $one['said'], $one['taken'], $one['agrees']], $told['twice']));
        $nothing = array_fill_keys(['spend', 'return', 'other_sales', 'goods', 'delivery', 'fees', 'returns', 'comes_later', 'paid_later'], 0);
        self::assertSame('14000.00', ScenarioModels::find('group')->run(Supposed::plain(['days' => 30], ['c1' => [...$nothing, 'order_value' => 1, ...$told['parts']['c1']]]))->lines['result']->told(2));

        // The same where only the figures and the books of the company speak, or one of them beside a scenario.
        self::assertSame(['c1' => ['fixed' => '3000']], FromAreas::of([], ['c1' => ['service_costs' => '12000', 'fixed' => '15000']])['parts']);
        self::assertSame('3000', FromAreas::of([$books], ['c1' => ['service_costs' => '12000', 'fixed' => '1']])['parts']['c1']['fixed']);
        self::assertSame('0', FromAreas::of([$plans], ['c1' => ['service_costs' => '1', 'fixed' => '2000']])['parts']['c1']['fixed']);
        // What an area of hands costs is no bill of a service, and one company says nothing of another.
        $hands = self::area('operations', ['arriving' => 1, 'minutes' => 60, 'people' => 1, 'hours' => 1, 'again' => 0, 'days' => 10, 'waiting' => 0, 'hour_price' => 2, 'other_each' => 0]);
        self::assertSame([], FromAreas::of([$hands, $plans])['twice']);
        self::assertSame([], FromAreas::of([$books], ['c2' => ['service_costs' => '12000', 'fixed' => null]])['twice']);
    }

    #[Test]
    public function money_nobody_told_to_be_restricted_is_not_handed_on_as_nought(): void
    {
        $area = self::area('treasury', ['days' => 30], ['c1' => ['opening' => 100, 'receipts' => 0, 'receipts_share' => 100, 'operations' => 0, 'suppliers' => 0, 'debt_and_tax' => 0, 'other' => 0, 'funding' => 0, 'from_others' => 0, 'to_others' => 0, 'kept_least' => 0]]);
        $area['in'] = $area['in']->with('restricted', '0', 'c1', Supposed::USUAL);

        self::assertArrayNotHasKey('restricted', FromAreas::of([$area])['parts']['c1']);
    }

    /** @return array{model: string, company: string, in: Supposed, out: mixed} */
    private static function area(string $model, array $whole, array $parts = []): array
    {
        $in = Supposed::plain($whole, $parts);

        return ['model' => $model, 'company' => 'c1', 'in' => $in, 'out' => ScenarioModels::find($model)->run($in)];
    }

    /** A hundred at 100, of which ten come back: they leave 1,900 before advertising. */
    private static function selling(array $but): array
    {
        return [...array_fill_keys(['reduction', 'demand', 'payment', 'payment_each', 'ads', 'fixed', 'tax'], 0), 'price' => 100, 'pieces' => 100, 'piece_cost' => 60, 'delivery' => 5, 'commission' => 10, 'returns' => 10, 'lost_on_return' => 20, ...$but];
    }
}
