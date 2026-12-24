<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * One way beside another: what each is after, what it asks for, what its work brings in every case, and what stands
 * against it. No winner is named, because what is given up for what is the decision itself.
 */
final readonly class AlternativesCompared
{
    private const FIGURES = ['net_cash', 'lowest_cash', 'npv', 'payback', 'return_on_investment'];

    public function __construct(private PlanStanding $standing) {}

    /**
     * @param  array<string, LegalStanding>  $law  as its reader may see it
     * @return array<string, mixed>
     */
    public function one(Knowledge $who, StrategyPlan $plan, StrategyPlanVersion $version, array $law, User $reader): array
    {
        $initiatives = $version->initiatives()->orderBy('position')->get();
        $money = PlanStanding::showsMoney($reader, (int) $version->legal_entity_id);
        $risks = array_count_values(array_map(static fn (array $one): string => $one['effect'] ?? 'not_said', $version->risks));

        return [
            'id' => (int) $plan->id, 'name' => $plan->name, 'version' => $version->version, 'state' => $version->state, 'starts_on' => $version->starts_on?->toDateString(), 'ends_on' => $version->ends_on?->toDateString(),
            'countries' => $version->countries ?? [], 'budget' => $money ? PlanStanding::budget($version) : null, 'money_is_withheld' => ! $money && PlanStanding::statesMoney($version), 'work_without_a_budget' => $initiatives->whereNull('budget_amount')->count(),
            'goals' => $version->keyResults()->orderBy('position')->get()->map(static fn (StrategyKeyResult $one): array => [
                'name' => $one->name, 'metric' => $one->metric, 'over' => $one->over, 'unit' => $one->unit, 'currency' => $one->currency, 'target' => (string) BigDecimal::of($one->target)->strippedOfTrailingZeros(), 'target_on' => $one->target_on->toDateString(),
            ])->all(),
            'work' => $initiatives->map(static fn (StrategyInitiative $one): array => [
                'name' => $one->name, 'due_on' => $one->due_on?->toDateString(), 'currency' => $one->figures['currency'] ?? null,
                // Each case as the engine worked it out. A case nobody wrote is not there, and they are not added up over pieces of work.
                'cases' => ! $money ? null : (array_map(static fn (array $case): array => ['name' => $case['name'] ?? null, 'figures' => array_intersect_key($case['figures'] ?? [], array_flip(self::FIGURES))], array_filter($one->figures['cases'] ?? [])) ?: null),
            ])->all(),
            'risks' => ['count' => count($version->risks), 'by_effect' => (object) $risks],
            'assumptions' => ['count' => count($version->assumptions), 'assumed' => count(array_filter($version->assumptions, static fn (array $one): bool => $one['basis'] === 'assumed'))],
            'law' => array_map(static fn (LegalStanding $one): array => ['state' => $one->state, 'said' => $one->said()], $law),
            'in_the_way' => array_values(array_map(static fn (array $one): Said => $one['said'], array_filter($this->standing->open($who, $plan, $version, $law), static fn (array $one): bool => $one['is_in_the_way']))),
            'trade_off' => $version->trade_off,
        ];
    }
}
