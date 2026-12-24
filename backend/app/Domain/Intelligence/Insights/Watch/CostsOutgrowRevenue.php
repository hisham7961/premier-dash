<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\RoundingMode;

/** Expenses that grew while the income of the same months did not grow with them. */
final class CostsOutgrowRevenue extends MonthByMonth
{
    protected const USUAL = ['percent' => '5', 'points' => '10', 'urgent' => '30'];

    protected const SCALES = ['percent', 'points', 'urgent'];

    public function key(): string
    {
        return 'costs_outgrow_revenue';
    }

    public function permission(): string
    {
        return Permissions::FINANCE_VIEW_EXPENSES;
    }

    public function alsoNeeds(Insight $found): array
    {
        return self::andAlso(Permissions::FINANCE_VIEW);
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        [$months, $monthsBefore] = self::monthsBeside($context);
        $readFrom = HistoricalCoverage::importedFrom([FactSource::OPERATING_EXPENSE_LINES, FactSource::INCOME_LINES], $context)?->toDateString();

        // A month that was read in part holds less than was spent, and nothing in its sum says so.
        if ($readFrom !== null && $readFrom > $monthsBefore->startDate()) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        $known = [];

        foreach (['operating_expenses' => 'the operating expenses', 'ledger_revenue' => 'the income posted'] as $metric => $called) {
            $known[$metric] = [$this->reading->amount($this->reading->total($metric, $context->withRange($months), $user)), $this->reading->amount($this->reading->total($metric, $context->withRange($monthsBefore), $user))];

            if ($known[$metric][0] === null) {
                return Unavailable::metricUnavailable($called, $metric === 'ledger_revenue' ? 'الدخل المرحّل' : 'المصروفات التشغيلية');
            }
        }

        [$costs, $costsBefore] = $known['operating_expenses'];
        [$income, $incomeBefore] = $known['ledger_revenue'];
        $rise = $this->reading->change($costs, $costsBefore);
        $grew = $this->reading->change($income, $incomeBefore);

        if ($rise === null || $grew === null) {
            return Unavailable::tooLittleHistory(2, 1, 'comparable periods', 'فترة قابلة للمقارنة');
        }

        $apart = $rise->minus($grew);
        // March is longer than February, and what is spent each day grows by a tenth with it.
        $byDay = $this->reading->change($costs->dividedBy($months->days(), 6, RoundingMode::HalfUp), $costsBefore->dividedBy($monthsBefore->days(), 6, RoundingMode::HalfUp));

        if ($rise->isLessThan($this->limit('percent')) || $byDay?->isLessThan($this->limit('percent')) === true || $apart->isLessThan($this->limit('points'))) {
            return [];
        }

        $of = $context->reportingCurrency;

        return [$this->found($context, $apart->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'rise' => Figures::percent($rise), 'grew' => Figures::percent($grew), 'costs' => Figures::money($costs, $of), 'costs_before' => Figures::money($costsBefore, $of),
            'income' => Figures::money($income, $of), 'income_before' => Figures::money($incomeBefore, $of), 'limit' => $this->at('percent').'%', 'points' => $this->at('points'),
        ], [
            'current' => Figures::money($costs, $of), 'previous' => Figures::money($costsBefore, $of), 'change_percent' => Figures::percent($rise),
            'income' => Figures::money($income, $of), 'income_before' => Figures::money($incomeBefore, $of), 'income_change_percent' => Figures::percent($grew), 'points' => self::plain($apart),
        ], $apart, Insight::UP, where: ['route' => '/finance'], over: $months)];
    }
}
