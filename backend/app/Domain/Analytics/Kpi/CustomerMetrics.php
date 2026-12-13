<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\SalesOrder;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who is buying.
 *
 * Customers are identified by their COMMERCIAL partner — Odoo's top-level company record —
 * so a hospital's three delivery addresses count as one customer rather than three. Using
 * partner_id directly would make "new customers" rise every time someone adds a contact.
 */
class CustomerMetrics
{
    public function __construct(private readonly MoneyAggregator $aggregator) {}

    /**
     * New versus returning, by first-ever order date.
     *
     * "New" means the customer's first confirmed order anywhere in the mirrored history
     * falls inside the range — not merely that they had no order in the previous period,
     * which would relabel a dormant long-standing customer as new.
     *
     * @return array{new: Metric, returning: Metric, total: Metric}
     */
    public function newVersusReturning(MetricContext $context): array
    {
        if (($guard = $this->guard($context)) !== null) {
            return ['new' => $guard, 'returning' => $guard, 'total' => $guard];
        }

        $firstOrders = SalesOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->whereNotNull('commercial_partner_odoo_id')
            ->selectRaw('commercial_partner_odoo_id, MIN('.BusinessTime::localDate('date_order').') as first_order')
            ->groupBy('commercial_partner_odoo_id');

        $active = $this->baseQuery($context)
            ->whereNotNull('commercial_partner_odoo_id')
            ->select('commercial_partner_odoo_id')
            ->distinct();

        $rows = DB::query()
            ->fromSub($active, 'a')
            ->joinSub($firstOrders, 'f', 'f.commercial_partner_odoo_id', '=', 'a.commercial_partner_odoo_id')
            ->selectRaw(
                'COUNT(*) FILTER (WHERE f.first_order >= ? AND f.first_order < ?) as new_count, COUNT(*) as total_count',
                [$context->range->utcStart(), $context->range->utcEndExclusive()],
            )
            ->first();

        $new = (int) ($rows->new_count ?? 0);
        $total = (int) ($rows->total_count ?? 0);

        return [
            'new' => Metric::ok($new),
            'returning' => Metric::ok($total - $new),
            'total' => Metric::ok($total),
        ];
    }

    public function activeCustomerCount(MetricContext $context): Metric
    {
        if (($guard = $this->guard($context)) !== null) {
            return $guard;
        }

        return Metric::ok(
            (int) $this->baseQuery($context)
                ->whereNotNull('commercial_partner_odoo_id')
                ->distinct()
                ->count('commercial_partner_odoo_id'),
        );
    }

    /**
     * Top customers by confirmed order value.
     *
     * @return list<array{partner_odoo_id: int, name: string, value: ?string, orders: int, state: string}>
     */
    public function topCustomers(MetricContext $context, int $limit = 10): array
    {
        if ($this->guard($context) !== null) {
            return [];
        }

        $amount = $context->includeTax ? 'amount_total' : 'amount_untaxed';

        $groups = $this->baseQuery($context)
            ->whereNotNull('commercial_partner_odoo_id')
            ->selectRaw('commercial_partner_odoo_id, MAX(partner_name) as partner_label, currency_code as agg_currency, '.BusinessTime::localDate('date_order')." as agg_date, company_id as agg_company, SUM({$amount}) as agg_amount, COUNT(*) as agg_count")
            ->groupBy('commercial_partner_odoo_id', 'agg_currency', 'agg_date', 'agg_company')
            ->get()
            ->groupBy('commercial_partner_odoo_id');

        $result = [];

        foreach ($groups as $partnerId => $rows) {
            $metric = $this->aggregator->fold($rows, $context->reportingCurrency);

            $result[] = [
                'partner_odoo_id' => (int) $partnerId,
                'name' => (string) ($rows->first()->partner_label ?? '—'),
                'value' => $metric->decimal(),
                'orders' => (int) $rows->sum(static fn ($r) => (int) $r->agg_count),
                'state' => $metric->state,
            ];
        }

        usort($result, static fn (array $a, array $b) => BigDecimal::of($b['value'] ?? '0')
            ->compareTo(BigDecimal::of($a['value'] ?? '0')));

        return array_slice($result, 0, $limit);
    }

    /** @return Builder<SalesOrder> */
    private function baseQuery(MetricContext $context): Builder
    {
        return SalesOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $context->companyIds)
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->where('date_order', '>=', $context->range->utcStart())
            ->where('date_order', '<', $context->range->utcEndExclusive());
    }

    private function guard(MetricContext $context): ?Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return null;
    }
}
