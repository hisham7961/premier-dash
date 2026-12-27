<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * What has to be paid in the days ahead against what is there and what is owed to the company: bills,
 * purchases committed, recurring costs, plans, tax worked out and legal costs that were agreed.
 *
 * It speaks before the money runs short, which is what the forecast of cash tells.
 */
final class CommitmentsAhead extends MonthByMonth
{
    protected const USUAL = ['days' => '60', 'share' => '75', 'urgent' => '95'];

    protected const SCALES = ['share'];

    private const PAID = ['outflow', 'assumed_outflow', 'planned_outflow', 'tax_worked_out', 'legal_costs_agreed'];

    private const RECEIVED = ['inflow', 'planned_inflow', 'told_inflow'];

    public function __construct(QueryEngine $engine, Reading $reading, private readonly CashFlowEngine $cash)
    {
        parent::__construct($engine, $reading);
    }

    public function key(): string
    {
        return 'commitments_ahead';
    }

    public function permission(): string
    {
        return Permissions::FINANCE_VIEW;
    }

    public function alsoNeeds(Insight $found): array
    {
        return [
            Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::PURCHASES_VIEW,
        ];
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $days = min(365, (int) $this->at('days'));
        $statement = $this->cash->statement($context, Horizon::of(BusinessTime::today(), $days, Horizon::suggestGrain($days)), Stratum::EXPECTED, Scenario::BASE);
        $there = $this->reading->amount($statement->opening);
        $paid = array_fill_keys(self::PAID, BigDecimal::zero());
        $received = BigDecimal::zero();
        $worst = null;

        foreach ($statement->buckets as $bucket) {
            $out = BigDecimal::zero();

            foreach ([...self::PAID, ...self::RECEIVED] as $line) {
                $amount = $bucket[$line] instanceof Metric ? $this->reading->amount($bucket[$line]) : null;

                if ($amount === null || $there === null) {
                    return Unavailable::metricUnavailable('what has to be paid and received ahead', 'ما سيُدفع وما سيُقبض في الأيام القادمة');
                }

                if (in_array($line, self::RECEIVED, true)) {
                    $received = $received->plus($amount);
                } else {
                    $paid[$line] = $paid[$line]->plus($amount);
                    $out = $out->plus($amount);
                }
            }

            $worst = $worst === null || $out->isGreaterThan($worst['out']) ? ['out' => $out, 'on' => (string) $bucket['bucket']] : $worst;
        }

        $due = self::sum($paid);
        $has = $there?->plus($received);
        // With nothing there and nothing to come, whatever is due is more than there is.
        $share = $has !== null && $has->isPositive() ? self::share($due, $has) : ($due->isPositive() ? BigDecimal::of(100) : BigDecimal::zero());

        if ($has === null || $share->isLessThan($this->limit('share'))) {
            return [];
        }

        $of = $statement->opening->money()?->currency ?? $context->reportingCurrency;
        $money = static fn (BigDecimal $amount): string => (string) Figures::money($amount, $of);

        return [$this->found($context, $share->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'due' => $money($due), 'days' => (string) $days, 'share' => Figures::percent($share), 'there' => $money($there), 'received' => $money($received),
            'worst' => $money($worst['out']), 'on' => $worst['on'], 'limit' => $this->at('share').'%',
        ], [
            'due' => $money($due), 'there' => $money($there), 'to_receive' => $money($received), 'share_percent' => Figures::percent($share), 'horizon_days' => $days,
            'bills_and_orders' => $money($paid['outflow']), 'recurring_costs' => $money($paid['assumed_outflow']), 'plans' => $money($paid['planned_outflow']),
            'tax_worked_out' => $money($paid['tax_worked_out']), 'legal_costs' => $money($paid['legal_costs_agreed']), 'largest_on' => $worst['on'],
        ], $share, Insight::UP, where: ['route' => '/finance', 'query' => ['view' => 'cash_flow', 'days' => $days]])];
    }
}
