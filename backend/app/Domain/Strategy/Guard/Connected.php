<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Models\StrategyIncident;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which open incidents may have to do with each other.
 *
 * What often leads to what is known of any business: late supply empties a shelf, and an empty shelf sells
 * nothing. That two of them are open at once is shown as that and is no proof.
 */
final class Connected
{
    private const LEADS_TO = [
        'supplier_late' => ['stock_runs_out', 'deliveries_late'],
        'supplier_dearer' => ['margin_erodes'],
        'hangs_on_one_supplier' => ['supplier_late', 'supplier_dearer'],
        'stock_runs_out' => ['sales_fall', 'falls_product', 'falls_category', 'deliveries_late', 'behind_target'],
        'deliveries_late' => ['customer_buys_less', 'fewer_return', 'subscribers_leave'],
        'customer_buys_less' => ['sales_fall', 'falls_country', 'falls_sales_team', 'behind_target'],
        'fewer_return' => ['sales_fall', 'behind_target'],
        'falls_product' => ['sales_fall', 'too_much_stock', 'mix_shifts'],
        'falls_category' => ['sales_fall', 'too_much_stock', 'mix_shifts'],
        'sales_fall' => ['cash_runs_short', 'costs_outgrow_revenue', 'behind_target'],
        'subscribers_leave' => ['subscriptions_shrink'],
        'mix_shifts' => ['margin_erodes'],
        'customers_pay_late' => ['cash_runs_short'],
        'too_much_stock' => ['cash_runs_short'],
        'costs_outgrow_revenue' => ['cash_runs_short', 'off_budget'],
        'told_from_outside' => ['sales_fall', 'falls_product', 'falls_country', 'customer_buys_less'],
        'data_late' => ['data_doubtful'],
        // What connected sources tell of.
        'source_stands_still' => ['source_changed'],
        'ad_budget_moved' => ['sales_fall', 'new_customers_dearer', 'margin_erodes', 'ad_spend_off_plan'],
        'ads_tire' => ['new_customers_dearer', 'sales_fall', 'ad_claims_beyond_sales'],
        'ad_spend_off_plan' => ['margin_erodes', 'cash_runs_short'],
        'ads_without_stock' => ['new_customers_dearer', 'sales_fall'],
        'new_customers_dearer' => ['margin_erodes'],
        'sold_below_cost' => ['margin_erodes'],
        'offer_loses' => ['margin_erodes'],
        'little_left' => ['margin_erodes'],
        'returns_rise' => ['margin_erodes', 'work_sent_back'],
        'orders_unpaid' => ['cash_runs_short'],
        'payout_late' => ['cash_runs_short'],
        'payout_short' => ['cash_runs_short', 'records_apart'],
        'cod_overdue' => ['cash_runs_short'],
        'fee_rose' => ['margin_erodes', 'payout_short'],
        'dispute_ends' => ['payout_short'],
        'order_late' => ['stock_ends', 'stock_runs_out', 'sales_fall'],
        'stock_ends' => ['sales_fall', 'ads_without_stock'],
        'goods_dearer' => ['margin_erodes', 'little_left'],
        'carrier_worse' => ['returns_rise', 'work_late', 'cod_overdue'],
        'lot_expires' => ['margin_erodes'],
        'service_down' => ['sales_fall', 'subscribers_leave', 'work_late'],
        'cloud_cost_jumps' => ['cash_runs_short', 'costs_outgrow_revenue'],
        'work_waits' => ['work_late', 'work_slows'],
        'work_sent_back' => ['work_late', 'work_slows'],
        'budget_limit' => ['off_budget', 'cash_runs_short'],
        'money_missing' => ['cash_runs_short'],
        'beside_agreement' => ['goods_dearer', 'margin_erodes'],
        'paid_twice' => ['costs_outgrow_revenue', 'cash_runs_short'],
    ];

    public static function leads(string $one, string $to): bool
    {
        return in_array($to, self::LEADS_TO[$one] ?? [], true);
    }

    /** @return list<array{incident: StrategyIncident, how: string}> as whoever reads may see them */
    public static function with(StrategyIncident $incident): array
    {
        $after = self::LEADS_TO[$incident->cause] ?? [];
        $before = array_keys(array_filter(self::LEADS_TO, static fn (array $to): bool => in_array($incident->cause, $to, true)));
        /** @var Collection<int, StrategyIncident> $others */
        $others = StrategyIncident::query()->where('legal_entity_id', $incident->legal_entity_id)->whereKeyNot($incident->id)
            ->whereIn('state', [...StrategyIncident::LIVE, StrategyIncident::SNOOZED])->whereIn('cause', [...$before, ...$after])->orderByDesc('last_seen_at')->limit(10)->get();

        return $others->map(static fn (StrategyIncident $one): array => ['incident' => $one, 'how' => in_array($one->cause, $before, true) ? 'may_lead_here' : 'may_follow'])->all();
    }
}
