<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\WhatIf\Assumption;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Strategy\Said;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use Illuminate\Support\Str;

/**
 * The ways to go on from an incident, doing nothing always among them.
 *
 * Each is tried on the books by the engine of assumptions, with percentages that are written beside it.
 * They are assumptions and no forecast: what a call to a customer will bring nobody knows, and what it
 * would be worth if it brought five of a hundred can be worked out.
 */
final readonly class Ways
{
    public const NOTHING = 'do_nothing';

    /** What a simulation shows of the books, so whoever may not read them is not shown it. */
    public const SIMULATED_NEEDS = [Permissions::STRATEGY_VIEW_FINANCE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES];

    /** What is shown of a simulation; the engine works out more. */
    private const SHOWN = ['revenue', 'cost_of_sales', 'gross_profit', 'operating_expenses', 'net_profit'];

    private const LIGHT = StrategyRemedy::LIGHT;

    private const MATERIAL = StrategyRemedy::MATERIAL;

    /**
     * How heavy it is, its risk, its effort, who does it, what is assumed, the figure that will tell, the
     * way it has to go, after how many days, and by how much where that follows from the assumption.
     */
    private const WAYS = [
        'call_who_buys_less' => [self::LIGHT, 'low', 'low', 'sales', [Lever::SALES_VOLUME => '5'], 'revenue', 'up', 30, '5'],
        'run_an_offer' => [self::MATERIAL, 'medium', 'medium', 'sales', [Lever::SELLING_PRICE => '-5', Lever::SALES_VOLUME => '10'], 'revenue', 'up', 30, '4.5'],
        'raise_prices' => [self::MATERIAL, 'high', 'low', 'owner', [Lever::SELLING_PRICE => '3'], 'margin_percent', 'up', 60, null],
        'ask_for_better_cost' => [self::LIGHT, 'low', 'medium', 'purchasing', [Lever::PURCHASE_COST => '-3'], 'margin_percent', 'up', 60, null],
        'give_less_discount' => [self::MATERIAL, 'medium', 'low', 'sales', [Lever::SELLING_PRICE => '1'], 'discount_rate', 'down', 30, null],
        'sell_what_earns_more' => [self::LIGHT, 'low', 'low', 'sales', [], 'margin_percent', 'up', 30, null],
        'call_the_customer' => [self::LIGHT, 'low', 'low', 'sales', [], 'revenue', 'up', 30, null],
        'offer_terms' => [self::MATERIAL, 'medium', 'low', 'sales', [], 'revenue', 'up', 60, null],
        'win_other_customers' => [self::LIGHT, 'low', 'high', 'sales', [Lever::SALES_VOLUME => '5'], 'customer_count', 'up', 90, null],
        'call_before_renewal' => [self::LIGHT, 'low', 'low', 'sales', [], 'recurring_revenue', 'up', 30, null],
        'go_through_the_costs' => [self::LIGHT, 'low', 'low', 'finance', [Lever::OPERATING_EXPENSES => '-5'], 'operating_expenses', 'down', 30, '-5'],
        'hold_new_costs' => [self::MATERIAL, 'medium', 'low', 'owner', [Lever::OPERATING_EXPENSES => '-10'], 'operating_expenses', 'down', 30, '-10'],
        'collect_what_is_open' => [self::LIGHT, 'low', 'low', 'finance', [], 'collections', 'up', 30, null],
        'put_payments_in_order' => [self::LIGHT, 'low', 'low', 'finance', [], null, null, 30, null],
        'put_off_purchases' => [self::MATERIAL, 'medium', 'low', 'purchasing', [], 'purchase_total', 'down', 30, null],
        'tighten_terms' => [self::MATERIAL, 'medium', 'medium', 'finance', [], 'collections', 'up', 60, null],
        'order_now' => [self::MATERIAL, 'low', 'low', 'purchasing', [], 'qty_delivered', 'up', 30, null],
        'tell_who_waits' => [self::LIGHT, 'low', 'low', 'sales', [], null, null, 14, null],
        'ask_another_supplier' => [self::LIGHT, 'low', 'medium', 'purchasing', [], 'receipt_on_time_rate', 'up', 60, null],
        'stop_ordering_it' => [self::LIGHT, 'low', 'low', 'purchasing', [], 'purchase_qty_ordered', 'down', 60, null],
        'clear_the_shelf' => [self::MATERIAL, 'medium', 'medium', 'sales', [], 'qty_ordered', 'up', 30, null],
        'ask_other_offers' => [self::LIGHT, 'low', 'medium', 'purchasing', [], 'purchase_cost', 'down', 60, null],
        'agree_on_a_day' => [self::LIGHT, 'low', 'low', 'purchasing', [], 'receipt_on_time_rate', 'up', 60, null],
        'order_earlier' => [self::LIGHT, 'low', 'low', 'purchasing', [], 'receipt_on_time_rate', 'up', 60, null],
        'add_a_supplier' => [self::MATERIAL, 'medium', 'high', 'purchasing', [], 'supplier_count', 'up', 90, null],
        'oldest_first' => [self::LIGHT, 'low', 'low', 'warehouse', [], 'delivery_on_time_rate', 'up', 30, null],
        'more_hands' => [self::MATERIAL, 'medium', 'high', 'owner', [Lever::OPERATING_EXPENSES => '3'], 'delivery_on_time_rate', 'up', 60, null],
        'show_it_more' => [self::LIGHT, 'low', 'low', 'sales', [], 'revenue', 'up', 30, null],
        'order_more_of_it' => [self::MATERIAL, 'medium', 'medium', 'purchasing', [], 'revenue', 'up', 60, null],
        'plan_the_days_left' => [self::LIGHT, 'low', 'medium', 'sales', [Lever::SALES_VOLUME => '5'], 'revenue', 'up', 30, '5'],
        'look_into_it' => [self::LIGHT, 'low', 'low', 'owner', [], null, null, 14, null],
        'answer_it' => [self::MATERIAL, 'medium', 'medium', 'owner', [], 'revenue', 'up', 60, null],
        'have_it_read_again' => [self::LIGHT, 'low', 'low', 'administrator', [], null, null, 7, null],
        'go_through_the_campaigns' => [self::LIGHT, 'low', 'low', 'sales', [], null, null, 14, null],
        'tell_who_advertises' => [self::LIGHT, 'low', 'low', 'sales', [], null, null, 14, null],
        'check_the_price' => [self::LIGHT, 'low', 'low', 'sales', [], null, null, 14, null],
        'ask_why_it_comes_back' => [self::LIGHT, 'low', 'low', 'warehouse', [], null, null, 14, null],
        'ask_who_has_not_paid' => [self::LIGHT, 'low', 'low', 'sales', [], null, null, 14, null],
        'ask_the_payer' => [self::LIGHT, 'low', 'low', 'finance', [], null, null, 14, null],
        'answer_the_dispute' => [self::LIGHT, 'low', 'low', 'finance', [], null, null, 14, null],
        'look_at_the_service' => [self::LIGHT, 'low', 'low', 'administrator', [], null, null, 14, null],
        'give_back_what_is_idle' => [self::LIGHT, 'low', 'medium', 'administrator', [], null, null, 14, null],
        'decide_before_it_ends' => [self::LIGHT, 'low', 'low', 'owner', [], null, null, 14, null],
        'set_a_new_day' => [self::LIGHT, 'low', 'low', 'administrator', [], null, null, 14, null],
        'close_the_warnings' => [self::LIGHT, 'low', 'medium', 'administrator', [], null, null, 14, null],
        'look_at_the_step' => [self::LIGHT, 'low', 'low', 'owner', [], null, null, 14, null],
        'ask_what_was_agreed' => [self::LIGHT, 'low', 'low', 'purchasing', [], null, null, 14, null],
        'ask_the_carrier' => [self::LIGHT, 'low', 'low', 'warehouse', [], null, null, 14, null],
    ];

    private const OF = [
        'sales' => ['call_who_buys_less', 'run_an_offer', 'raise_prices'],
        'target' => ['plan_the_days_left', 'run_an_offer'],
        'margin' => ['ask_for_better_cost', 'raise_prices', 'give_less_discount'],
        'mix' => ['sell_what_earns_more', 'give_less_discount'],
        'customers' => ['call_the_customer', 'offer_terms'],
        'spread' => ['win_other_customers'],
        'renewals' => ['call_before_renewal', 'offer_terms'],
        'costs' => ['go_through_the_costs', 'hold_new_costs'],
        'cash' => ['collect_what_is_open', 'put_payments_in_order', 'put_off_purchases'],
        'collect' => ['collect_what_is_open', 'tighten_terms'],
        'stock_out' => ['order_now', 'tell_who_waits', 'ask_another_supplier'],
        'overstock' => ['stop_ordering_it', 'clear_the_shelf'],
        'supply_price' => ['ask_other_offers', 'raise_prices'],
        'supply_late' => ['agree_on_a_day', 'order_earlier', 'add_a_supplier'],
        'one_supplier' => ['ask_other_offers', 'add_a_supplier'],
        'delivery' => ['oldest_first', 'more_hands'],
        'growth' => ['show_it_more', 'order_more_of_it'],
        'outside' => ['look_into_it', 'answer_it'],
        'look' => ['look_into_it'],
        'data' => ['have_it_read_again', 'look_into_it'],
        'advertising' => ['go_through_the_campaigns', 'look_into_it'],
        'advertising_stock' => ['tell_who_advertises', 'order_now'],
        'price' => ['check_the_price', 'look_into_it'],
        'returns' => ['ask_why_it_comes_back', 'look_into_it'],
        'unpaid' => ['ask_who_has_not_paid', 'look_into_it'],
        'payer' => ['ask_the_payer', 'look_into_it'],
        'dispute' => ['answer_the_dispute'],
        'service' => ['look_at_the_service'],
        'tool_costs' => ['give_back_what_is_idle', 'look_into_it'],
        'contract' => ['decide_before_it_ends'],
        'project' => ['set_a_new_day'],
        'warning' => ['close_the_warnings'],
        'process' => ['look_at_the_step'],
        'carrier' => ['ask_the_carrier'],
        'agreed' => ['ask_what_was_agreed', 'look_into_it'],
    ];

    /** Which lever goes on moving by itself where nothing is done. */
    private const GOES_ON = ['sales' => Lever::SALES_VOLUME, 'target' => Lever::SALES_VOLUME, 'costs' => Lever::OPERATING_EXPENSES];

    /** Figures a member of the finding can be told apart in. */
    private const CUT_BY = [
        'revenue' => ['product', 'category', 'country', 'sales_team', 'customer'], 'qty_ordered' => ['product'], 'qty_delivered' => ['product'],
        'purchase_qty_ordered' => ['product'], 'purchase_cost' => ['product', 'supplier'], 'receipt_on_time_rate' => ['supplier'],
    ];

    public function __construct(private SimulationEngine $whatIf) {}

    /** @return list<string> every way there is, for whoever checks that each has its words */
    public static function all(): array
    {
        return [...array_keys(self::WAYS), self::NOTHING];
    }

    /** @return list<string> */
    public static function measures(): array
    {
        return array_values(array_unique(array_filter(array_column(self::WAYS, 5))));
    }

    /**
     * Lays the ways beside an incident. One that is underway is not touched, and one that was turned down
     * or did not work is offered again only where something new was found.
     *
     * @param  array<string, Metric>|null  $books  what the simulation starts from, null where there is none
     */
    public function offer(StrategyIncident $incident, Finding $finding, ?array $books, bool $isNews): int
    {
        $known = $incident->remedies()->withoutGlobalScopes()->get()->keyBy('way');
        $new = 0;

        foreach ([...self::OF[$finding->question->ways], self::NOTHING] as $rank => $way) {
            $remedy = $known->get($way);
            $given = $this->way($way, $finding, $books) + ['rank' => $rank + 1, 'needs' => $incident->needs];

            if ($remedy === null) {
                $incident->remedies()->create(['legal_entity_id' => $incident->legal_entity_id, 'way' => $way, ...$given]);
                $new++;

                continue;
            }

            $isOver = in_array($remedy->state, [StrategyRemedy::DROPPED, StrategyRemedy::REFUSED, StrategyRemedy::MEASURED], true);

            if ($remedy->digest === $given['digest'] || ! ($remedy->state === StrategyRemedy::OFFERED || ($isOver && $isNews))) {
                continue;
            }

            $remedy->forceFill([
                ...$given, 'version' => $remedy->version + 1, 'state' => StrategyRemedy::OFFERED, 'title' => null, 'asked' => null,
                ...($isOver ? array_fill_keys(['because', 'holder_id', 'asked_by', 'approval_id', 'task_id', 'due_on', 'started_on', 'done_on', 'done_note', 'measure_on', 'before', 'after', 'change', 'outcome', 'measured_at'], null) + ['beside' => []] : []),
            ])->save();
        }

        return $new;
    }

    /** @return array<string, Metric> */
    public function books(MetricContext $context): array
    {
        return $this->whatIf->baseline($context);
    }

    /**
     * @param  array<string, Metric>|null  $books
     * @return array<string, mixed>
     */
    private function way(string $way, Finding $finding, ?array $books): array
    {
        [$weight, $risk, $effort, $role, $levers, $measure, $better, $days, $expected] = self::WAYS[$way]
            ?? [StrategyRemedy::NOTHING, Watching::rank($finding->severity) <= 1 ? 'high' : 'medium', 'none', 'nobody', self::goesOn($finding), null, null, 30, null];
        $simulated = $books === null || $levers === [] ? [] : $this->tried($books, $levers);
        $of = $finding->question->of;
        // A subject says what it is a member of where the same detector goes through more than one dimension.
        $cut = $of !== null && $finding->subject !== null && in_array($of, self::CUT_BY[$measure] ?? [], true) ? [$of => [Str::after($finding->subject, $of.':')]] : [];

        return [
            'weight' => $weight, 'risk' => $risk, 'effort' => $effort, 'role' => $role,
            'titled' => Said::of("strategy_guard.ways.{$way}.name")->toKept(), 'told' => Said::of("strategy_guard.ways.{$way}.what")->toKept(),
            'expected' => Said::of("strategy_guard.ways.{$way}.expected")->toKept(),
            'assumptions' => array_map(static fn (string $lever, string $percent): array => ['lever' => $lever, 'percent' => $percent], array_keys($levers), array_map(strval(...), $levers)),
            'simulated' => $simulated === [] ? [] : ['lines' => $simulated, 'days' => [$finding->days->startDate(), $finding->days->endDate()], 'needs' => self::SIMULATED_NEEDS],
            'measure' => $measure, 'measure_of' => array_filter(['company_id' => $finding->bookId, 'filters' => $cut]), 'better' => $better,
            'measure_days' => $days, 'expected_change' => $expected,
            'digest' => hash('sha256', implode('|', [$way, $finding->severity, $finding->digest()])),
        ];
    }

    /**
     * @param  array<string, Metric>  $books
     * @param  array<string, string>  $levers
     * @return list<array<string, mixed>>
     */
    private function tried(array $books, array $levers): array
    {
        $told = $this->whatIf->under($books, array_map(Assumption::of(...), array_keys($levers), $levers));

        return array_map(static fn (string $figure): array => [
            'figure' => $figure, 'now' => $told['baseline'][$figure]->toKept(), 'then' => $told['scenario'][$figure]->toKept(), 'change' => $told['impact'][$figure]['change']->toKept(),
        ], self::SHOWN);
    }

    /** @return array<string, string> what goes on by itself: the change that was found, once more */
    private static function goesOn(Finding $finding): array
    {
        $lever = self::GOES_ON[$finding->question->ways] ?? null;
        $change = $finding->figures['change_percent'] ?? null;

        return $lever === null || $finding->question->of !== null || ! is_string($change) || preg_match('/^-?\d+(\.\d+)?/', $change, $number) !== 1
            || bccomp(ltrim($number[0], '-'), '100', 4) > 0 ? [] : [$lever => $number[0]];
    }
}
