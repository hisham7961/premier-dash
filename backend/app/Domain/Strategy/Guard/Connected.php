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
    ];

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
