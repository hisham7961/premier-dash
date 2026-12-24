<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyObjective;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanLink;
use App\Models\StrategyPlanReading;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanStep;
use App\Models\StrategyPlanVersion;
use App\Models\User;

final class Plans implements OneOfEach
{
    public function models(): array
    {
        return [
            'strategic plan' => StrategyPlan::class,
            'version of a strategic plan' => StrategyPlanVersion::class,
            'objective' => StrategyObjective::class,
            'key result' => StrategyKeyResult::class,
            'planned work' => StrategyInitiative::class,
            'reading of a key result' => StrategyPlanReading::class,
            'step of planned work' => StrategyPlanStep::class,
            'review of a strategic plan' => StrategyPlanReview::class,
            'record hung on a plan' => StrategyPlanLink::class,
            'strategic analysis' => StrategyAnalysis::class,
            'point of a strategic analysis' => StrategyAnalysisItem::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $said = Said::of('strategy_plans.in_words', ['words' => 'Invented'])->toKept();
            $plan = StrategyPlan::query()->create($its + ['name' => 'Invented plan', 'started_by' => $by->id]);
            $version = StrategyPlanVersion::query()->create($its + ['strategy_plan_id' => $plan->id, 'version' => 1, 'origin' => 'person', 'name' => 'Invented plan', 'language' => 'en', 'made_by' => $by->id, 'writers' => [(int) $by->id]]);
            $of = $its + ['strategy_plan_version_id' => $version->id];
            StrategyObjective::query()->create($of + ['key' => 'one', 'name' => 'Invented', 'position' => 0]);
            StrategyKeyResult::query()->create($of + ['key' => 'two', 'objective_key' => 'one', 'name' => 'Invented', 'position' => 0, 'measure' => 'counted', 'over' => 'day', 'better' => 'up', 'unit' => 'shops', 'baseline_on' => '2027-01-31', 'target' => '2', 'target_on' => '2027-12-31']);
            StrategyInitiative::query()->create($of + ['key' => 'three', 'name' => 'Invented', 'position' => 0]);
            $on = $its + ['strategy_plan_id' => $plan->id];
            StrategyPlanReading::query()->create($on + ['key_result_key' => 'two', 'measured' => 'counted:shops:', 'on_day' => '2027-01-31', 'figure' => Metric::ok(1)->toKept(), 'noted_by' => $by->id, 'created_at' => now()]);
            StrategyPlanStep::query()->create($on + ['initiative_key' => 'three', 'state' => 'underway', 'on_day' => '2027-01-31', 'noted_by' => $by->id, 'created_at' => now()]);
            StrategyPlanReview::query()->create($on + ['strategy_plan_version_id' => $version->id, 'on_day' => '2027-01-31', 'found' => [], 'state' => 'open', 'digest' => str_repeat('a', 64)]);
            StrategyPlanLink::query()->create($on + ['item' => 'objective', 'item_key' => 'one', 'kind' => 'invented', 'record_type' => 'strategy_plans', 'record_id' => $plan->id, 'role' => 'serves', 'added_by' => $by->id]);
            $analysis = StrategyAnalysis::query()->create($its + ['kind' => 'swot', 'name' => 'Invented', 'state' => 'live', 'frame' => [], 'made_by' => $by->id]);
            StrategyAnalysisItem::query()->create($its + ['strategy_analysis_id' => $analysis->id, 'place' => 'strength', 'said' => $said, 'standing' => 'owner_stated', 'on_day' => '2027-01-31', 'found_by' => 'engine', 'state' => 'suggested', 'identity' => str_repeat('a', 64), 'created_at' => now()]);
        });
    }
}
