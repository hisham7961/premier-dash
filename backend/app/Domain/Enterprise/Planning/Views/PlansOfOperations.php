<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Enterprise\Views\ViewDefinition;

/** The same for what running the company costs: goods, deliveries, services, advertising and other costs. */
final class PlansOfOperations extends PlanView
{
    use OfPlans;

    public const KEY = 'excellence.plans';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('views.plans_of_work'), self::say('views.plans_of_work_about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D11.03', 'D05.12'], [], isKept: false);
    }

    protected function isWanted(HeldPlan $one): bool
    {
        return $one->direction() === BudgetMeasure::DIRECTION_SPEND;
    }
}
