<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Grounds;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Technology\PlansOfAMonth;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Intelligence\WhatIf\Models\SaasMonth;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Strategy\Said;

/** The last whole month of a subscription business, plan by plan, as its own page tells it. */
final readonly class SaasGround implements TellsAGround
{
    private const int PLANS = 12;

    public function __construct(private PlansOfAMonth $plans) {}

    public function model(): string
    {
        return SaasMonth::KEY;
    }

    public function permissions(): array
    {
        return [P::ENTERPRISE_VIEW_TECHNOLOGY];
    }

    public function takesSeveral(): bool
    {
        return false;
    }

    public function tellsWhatCame(): bool
    {
        return true;
    }

    public function of(Asked $ask): GroundTold
    {
        $company = $ask->named()[$ask->companies[0]];
        $month = $this->plans->month($ask->days);
        $its = $this->plans->model($company, $month, $ask->currency, null);
        $plans = $this->plans->plans($company, $month, $ask->currency, null);
        $parts = [];

        foreach (array_slice($plans, 0, self::PLANS) as $at => $one) {
            $many = Metric::ok($one['subscribers']);
            $parts['p'.$at] = ['name' => $one['name'] ?? (string) __('enterprise_whatif.ground.no_plan'), 'values' => [
                'subscribers' => Present::of($many, Unit::NUMBER, $month), 'price' => Present::of(Pooled::ratio($one['monthly'], $many), Unit::MONEY, $month), 'cost_each' => Present::of(Pooled::ratio($one['grows'], $many), Unit::MONEY, $month),
            ]];
        }

        return new GroundTold(['fixed' => Present::of($its['anyway'], Unit::MONEY, $month), 'months' => Present::told('1'), 'churn' => Present::of($its['told']['churn'], Unit::PERCENT, $month)], $parts,
            [Said::of('enterprise_whatif.ground.saas', ['from' => $month->startDate(), 'to' => $month->endDate()]), ...(count($plans) > self::PLANS ? [Said::of('enterprise_whatif.ground.rest_of_the_plans', ['n' => count($plans) - self::PLANS])] : [])]);
    }
}
