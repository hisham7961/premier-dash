<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Strategy\Planning\AnalysisDrawn;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyAnalysis;
use App\Models\StrategyAnalysisItem;
use App\Models\User;

/** What is told of an analysis: its points with what stands behind each, and what it comes to. */
final readonly class AnalysisAnswer
{
    public function __construct(private AnalysisDrawn $drawn) {}

    /** @return array<string, mixed> */
    public static function row(StrategyAnalysis $one): array
    {
        $count = static fn (string $state): int => $one->items()->where('state', $state)->count();

        return [
            'id' => (int) $one->id, 'kind' => PlanAnswer::coded('analyses', $one->kind), 'name' => $one->name, 'state' => PlanAnswer::coded('analysis_states', $one->state), 'frame' => (object) $one->frame,
            'plan' => $one->plan === null ? null : ['id' => (int) $one->plan->id, 'name' => $one->plan->name], 'points' => $count(StrategyAnalysisItem::KEPT), 'suggested' => $count(StrategyAnalysisItem::SUGGESTED),
            'made_by' => $one->madeBy?->name, 'made_at' => $one->created_at?->toIso8601String(), 'looked_at' => $one->looked_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function whole(Knowledge $who, StrategyAnalysis $analysis, User $reader): array
    {
        $items = $analysis->items()->with('decidedBy')->whereIn('state', [StrategyAnalysisItem::KEPT, StrategyAnalysisItem::SUGGESTED])->orderByRaw("case weight when 'high' then 0 when 'medium' then 1 when 'low' then 2 else 3 end")->orderBy('id')->get();
        [$kept, $suggested] = $items->partition(static fn (StrategyAnalysisItem $one): bool => $one->state === StrategyAnalysisItem::KEPT);

        return [
            ...self::row($analysis), 'items' => $kept->map(self::point(...))->values()->all(), 'suggestions' => $suggested->map(self::point(...))->values()->all(),
            'withheld' => $analysis->items()->whateverItNeeds()->whereIn('state', [StrategyAnalysisItem::KEPT, StrategyAnalysisItem::SUGGESTED])->count() - $items->count(),
            'drawn' => $this->drawn->of($who, $analysis, $kept->values(), $reader),
        ];
    }

    /** @return array<string, mixed> */
    public static function point(StrategyAnalysisItem $one): array
    {
        return [
            'id' => (int) $one->id, 'place' => PlanAnswer::coded('places', $one->place), 'state' => PlanAnswer::coded('point_states', $one->state), 'found_by' => $one->found_by,
            // What a person wrote stays in their words and language. What an engine found is said in both.
            'text' => $one->text, 'language' => $one->language, 'said' => $one->said === null ? null : Said::fromKept($one->said), 'says' => array_diff_key([...$one->says ?? [], ...$one->partyId() === null ? [] : ['party_id' => $one->partyId()]], ['figures' => 1]) ?: null, 'figures' => PlanAnswer::worked($one->says['figures'] ?? null),
            'weight' => $one->weight, 'standing' => $one->standing, 'on' => PlanAnswer::day($one->on_day), 'replaced_by' => $one->replaced_by_id === null ? null : (int) $one->replaced_by_id,
            'decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(), 'decided_because' => $one->decided_because,
        ];
    }
}
