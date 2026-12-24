<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Planning\GoalsMeasured;
use App\Domain\Strategy\Planning\PlanPages;
use App\Domain\Strategy\Planning\PlanProgress;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\User;

/** The plans of one company, their goals, and how far each has come. */
final class StrategyPlansTool extends StrategyTool
{
    private const PLANS = 4;

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly GoalsMeasured $goals)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_plans';
    }

    public function purpose(): string
    {
        return 'The strategic plans of the company, the goals with their first figure, target and what was measured, and the work that serves them. "Not known" means that it was not measured or that the days were not read: say so. A target is not a forecast.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $plans = self::seen($lines, static fn () => StrategyPlan::query()->whereIn('state', [StrategyPlan::IN_FORCE, StrategyPlan::DRAFT]));

        $lines->count('plans', (clone $plans)->count());

        foreach ($lines->first($plans->with('inForce')->orderByRaw("case state when 'in_force' then 0 else 1 end")->orderByDesc('id'), self::PLANS) as $plan) {
            $link = PlanPages::plan((int) $plan->id);
            $version = $plan->inForce;
            $lines->name('named', 'plan:'.$plan->id, $plan->name);
            $lines->add($plan->name, $version?->summary, $version === null ? Kinds::DRAFT : Kinds::APPROVED, Said::of('strategy_plans.states.'.$plan->state), $version?->ends_on?->toDateString(), $link, ['plan', (int) $plan->id]);

            if (! $version instanceof StrategyPlanVersion) {
                continue;
            }

            $lines->holdBack($version->keyResults()->whateverItNeeds()->count() !== $version->keyResults()->count());

            foreach ($this->goals->of($who, $version) as $goal) {
                $one = $goal['result'];
                $label = static fn (string $which): Said => Said::of('strategy_cso.tools.columns.'.$which);
                $lines->name('named', 'goal:'.$one->id, $one->name);
                $lines->add($one->name, $plan->name, $goal['actual']?->isAvailable() === true ? Kinds::MEASURED : null, Said::of('strategy_plans.progress.'.$goal['progress']->state), $one->target_on->toDateString(), $link, ['goal', (int) $one->id], [
                    'baseline' => [$label('baseline'), $goal['baseline']], 'actual' => [$label('actual'), $goal['actual']], 'target' => [$label('target'), $goal['progress']->target],
                ]);
            }

            $steps = PlanProgress::newest($plan);
            $lines->holdBack($version->initiatives()->whateverItNeeds()->count() !== $version->initiatives()->count());

            foreach ($version->initiatives()->orderBy('position')->get() as $one) {
                $state = $steps[$one->key]['state'] ?? 'not_begun';
                $lines->name('named', 'work:'.$one->id, $one->name);
                $lines->add($one->name, $one->what, $state === 'done' ? Kinds::CARRIED_OUT : Kinds::APPROVED, Said::of('strategy_plans.steps_of_work.'.$state), $one->due_on?->toDateString(), $link, ['initiative', (int) $one->id]);
            }
        }
    }
}
