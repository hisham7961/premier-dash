<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Planning\Limits;
use App\Domain\Enterprise\Planning\PlanLine;
use App\Domain\Enterprise\Planning\PlanReading;
use App\Domain\Enterprise\Tower\Raised\OfTheGuardians;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Planning\GoalsMeasured;
use App\Domain\Strategy\Planning\PlanPages;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyKeyResult;
use App\Models\StrategyPlan;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * What was agreed to be reached, and where it stands: the results of the plan in force, measured where the plans measure
 * them, and the budgets somebody approved with the limit that belongs to each. A figure nobody approved a target for is
 * none, and is not here.
 */
final readonly class TargetsNow
{
    public function __construct(private GoalsMeasured $goals, private CompanyKnowledge $knowledge, private PlanReading $plans, private EntityClock $clock, private StrategySwitch $switch) {}

    /**
     * Of one company, which is the one in scope.
     *
     * @return array{list: list<array<string, mixed>>, closed: bool, none: bool}
     */
    public function results(LegalEntity $company, User $reader): array
    {
        if (OfTheGuardians::openTo($reader, [(int) $company->id], $this->switch) === []) {
            return ['list' => [], 'closed' => true, 'none' => false];
        }

        $who = $this->knowledge->of($company);
        $list = [];
        $plans = StrategyPlan::query()->with('inForce')->where('legal_entity_id', $company->id)->where('state', StrategyPlan::IN_FORCE)->orderBy('id')->get();

        foreach ($plans as $plan) {
            foreach ($plan->inForce === null ? [] : $this->goals->of($who, $plan->inForce) as $one) {
                /** @var StrategyKeyResult $its */
                $its = $one['result'];
                $figure = $its->measure === StrategyKeyResult::METRIC && MetricRegistry::has((string) $its->metric) ? MetricRegistry::get($its->metric) : null;
                /** @var GoalProgress $progress */
                $progress = $one['progress'];
                $list[] = [
                    'key' => 'result-'.$its->id, 'company' => (int) $company->id, 'title' => $its->name, 'plan' => $plan->name, 'figure' => $figure === null ? null : ['en' => $figure->label, 'ar' => $figure->labelAr], 'baseline' => $one['baseline'], 'actual' => $one['actual'],
                    'target' => self::inTheUnitOf($its, (string) $its->target), 'due' => $its->target_on->toDateString(), 'state' => $progress->state, 'forecast' => $one['forecast'], 'who' => $its->person?->name, 'version' => (int) $plan->inForce->version,
                    'course' => array_column($one['readings'], 'value'), 'link' => PlanPages::plan((int) $plan->id),
                ];
            }
        }

        return ['list' => $list, 'closed' => false, 'none' => $plans->isEmpty()];
    }

    /**
     * Every approved budget of the period that runs today, with its limit.
     *
     * @return array{list: list<array<string, mixed>>, hidden: int}
     */
    public function budgets(LegalEntity $company, User $reader): array
    {
        $today = $this->clock->today($company)->toDateString();
        ['lines' => $lines, 'hidden' => $hidden] = $this->plans->of([(int) $company->id => $company], $today, $today, $reader->hasPermission(...), isWanted: static fn (mixed $one): bool => $one->isApproved() && ! $one->isBeside);

        return ['hidden' => $hidden, 'list' => array_map(static function (PlanLine $one) use ($company): array {
            $figure = MetricRegistry::get($one->plan->subject->measure);

            return [
                'key' => 'budget-'.$one->plan->key, 'company' => (int) $company->id, 'title' => ['en' => $figure->label.($one->plan->label === '' ? '' : ' ('.$one->plan->label.')'), 'ar' => $figure->labelAr.($one->plan->label === '' ? '' : ' ('.($one->plan->labelAr ?? $one->plan->label).')')],
                'planned' => $one->planned, 'actual' => $one->actual, 'share' => $one->share(), 'alert_at' => $one->plan->alertAt, 'isSpent' => $one->isSpent(), 'passed' => $one->isSpent() ? Limits::of($one) : null, 'until' => $one->until(),
                'link' => $one->plan->version === null ? '/budgets' : '/enterprise/budgets/'.$one->plan->version.'?entity='.$company->id,
            ];
        }, $lines)];
    }

    private static function inTheUnitOf(StrategyKeyResult $its, string $target): Metric
    {
        return $its->currency === null ? Metric::ok(BigDecimal::of($target)) : Metric::ok(Money::fromDatabase($target, trim($its->currency)));
    }

    /** How a state of a result reads. */
    public static function stateSaid(string $state): Said
    {
        return Said::of('strategy_plans.progress.'.$state);
    }
}
