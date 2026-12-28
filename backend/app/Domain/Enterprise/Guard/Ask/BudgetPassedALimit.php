<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Planning\Limits;
use App\Domain\Enterprise\Planning\PassedLimit;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/**
 * An approved budget of today that is used up, bound, near its end, or used faster than the days pass. What was spent of a
 * budget the older page of budgets knows is asked by the guardian of profit, and here only what is bound of it.
 */
final class BudgetPassedALimit extends OverACompany
{
    protected const USUAL = ['at_most' => '10'];

    public function __construct(string $key, string $right, private readonly Limits $limits)
    {
        parent::__construct($key, $right);
    }

    /** A budget is told to nobody who may not read its figure and its part. */
    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::TARGETS_VIEW, ...array_filter(explode(',', (string) ($found->figures['needs'] ?? '')))];
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $told = array_values(array_filter($this->limits->passed($company, static fn (string $right): bool => true), static fn (PassedLimit $one): bool => $one->kind === PassedLimit::BOUND || ! $one->line->plan->subject->isKnownToTheBudgetsPage()));

        return array_map(function (PassedLimit $one): Insight {
            $plan = $one->line->plan;
            $figure = MetricRegistry::get($plan->subject->measure);
            $share = self::number($one->line->share());
            $name = Said::of('enterprise_guard.names.budget', ['figure' => ['en' => $figure->label, 'ar' => $figure->labelAr], 'part' => ['en' => $plan->label, 'ar' => $plan->labelAr ?? $plan->label]]);

            return $this->found('budget_'.$one->kind, [
                'name' => $name, 'percent' => $share === null ? '0' : self::short($share), 'planned' => self::words($one->line->planned), 'actual' => self::words($one->line->actual), 'bound' => self::words($one->line->committed), 'day' => $one->line->until(),
            ], $one->kind === PassedLimit::FULL ? Insight::URGENT : Insight::NOTABLE, ['percent' => $share === null ? null : self::short($share), 'needs' => implode(',', $plan->subject->needs())], $share ?? 0,
                ['/enterprise/budgets/'.$plan->version, ['entity' => $one->line->company]], mb_substr('budget:'.$plan->key.':'.$one->line->from(), 0, 180), Insight::UP);
        }, array_slice($told, 0, (int) $this->at('at_most')));
    }
}
