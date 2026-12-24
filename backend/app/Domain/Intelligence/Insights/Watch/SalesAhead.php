<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Support\Figures;
use App\Models\User;

/** Sales forecast clearly below what the same number of months brought last, before the fall is there. */
final class SalesAhead extends MonthByMonth
{
    protected const USUAL = ['days' => '90', 'percent' => '15', 'urgent' => '35', 'worst_error' => '40'];

    protected const SCALES = ['percent', 'urgent'];

    public function __construct(QueryEngine $engine, Reading $reading, private readonly Ahead $ahead)
    {
        parent::__construct($engine, $reading);
    }

    public function key(): string
    {
        return 'sales_ahead';
    }

    public function permission(): string
    {
        return Permissions::SALES_VIEW;
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::DASHBOARD_VIEW_FORECASTS];
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $months = max(1, intdiv((int) $this->at('days'), 30));
        $told = $this->ahead->of('revenue', $months, $context, $user);
        $projection = $told['projection'];

        if (! $projection->available || $told['past'] === null) {
            return Unavailable::tooLittleHistory($projection->needs ?? $months, $projection->has ?? 0, 'whole months of sales', 'أشهر كاملة من المبيعات');
        }

        $error = $projection->accuracy->mape;

        // A forecast nobody could check, or that was far off on the months that are known, raises no alarm.
        if ($error === null || $error->isGreaterThan($this->limit('worst_error'))) {
            return new Unavailable(Unavailable::METRIC_UNAVAILABLE, [
                'en' => (string) __('watch.forecast_'.($error === null ? 'unchecked' : 'too_far_off'), ['error' => $error === null ? '' : Figures::percent($error)], 'en'),
                'ar' => (string) __('watch.forecast_'.($error === null ? 'unchecked' : 'too_far_off'), ['error' => $error === null ? '' : Figures::inline(Figures::percent($error))], 'ar'),
            ]);
        }

        $fall = $this->reading->change($told['expected'], $told['past'])?->negated();

        if ($fall === null || $fall->isLessThan($this->limit('percent'))) {
            return [];
        }

        $of = $context->reportingCurrency;

        return [$this->found($context, $fall->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE, [
            'percent' => Figures::percent($fall), 'months' => (string) $months, 'expected' => Figures::money($told['expected'], $of), 'past' => Figures::money($told['past'], $of),
            'error' => Figures::percent($error), 'ahead_from' => $told['from'], 'ahead_to' => $told['to'], 'limit' => $this->at('percent').'%',
        ], [
            'current' => Figures::money($told['expected'], $of), 'previous' => Figures::money($told['past'], $of), 'change_percent' => Figures::percent($fall->negated()),
            'low' => Figures::money($told['low'], $of), 'high' => Figures::money($told['high'], $of), 'forecast_error_percent' => Figures::percent($error), 'months_ahead' => $months,
        ], $fall, where: ['route' => '/statistics', 'query' => ['metric' => 'revenue', 'grain' => 'month']])];
    }
}
