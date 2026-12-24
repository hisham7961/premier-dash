<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Said;
use App\Models\StrategyInitiative;
use App\Models\StrategyPlanStep;
use Illuminate\Support\Collection;

/** The work of a plan in the order of its days: what waits for what, and where that cannot be as it is written. */
final class Roadmap
{
    /** @param  Collection<string, StrategyInitiative>  $initiatives  by their key */
    public static function goesInCircles(Collection $initiatives): bool
    {
        $left = $initiatives->map(static fn (StrategyInitiative $one): array => $one->waits_for)->all();

        do {
            $free = array_keys(array_filter($left, static fn (array $waits): bool => array_intersect($waits, array_keys($left)) === []));
            $left = array_diff_key($left, array_flip($free));
        } while ($free !== [] && $left !== []);

        return $left !== [];
    }

    /**
     * @param  Collection<string, StrategyInitiative>  $initiatives  by their key
     * @param  array<string, array{state: string}>  $steps  how far each is, from {@see PlanProgress::newest()}
     * @return list<array{key: string, order: int, is_late: bool, conflicts: list<Said>}> first what waits for nothing
     */
    public static function of(Collection $initiatives, array $steps, string $today): array
    {
        $rank = [];

        while (count($rank) < $initiatives->count()) {
            $next = $initiatives->filter(static fn (StrategyInitiative $one): bool => ! isset($rank[$one->key]) && array_diff($one->waits_for, array_keys($rank)) === []);

            if ($next->isEmpty()) {
                break;
            }

            $at = $rank === [] ? 0 : max($rank) + 1;
            $next->each(static function (StrategyInitiative $one) use (&$rank, $at): void {
                $rank[$one->key] = $at;
            });
        }

        return $initiatives->sortBy([
            static fn (StrategyInitiative $a, StrategyInitiative $b): int => ($a->starts_on?->toDateString() ?? '9999') <=> ($b->starts_on?->toDateString() ?? '9999'),
            static fn (StrategyInitiative $a, StrategyInitiative $b): int => ($rank[$a->key] ?? 0) <=> ($rank[$b->key] ?? 0),
        ])->values()->map(static function (StrategyInitiative $one) use ($initiatives, $steps, $rank, $today): array {
            $state = $steps[$one->key]['state'] ?? StrategyPlanStep::NOT_BEGUN;
            $isOver = in_array($state, [StrategyPlanStep::DONE, StrategyPlanStep::DROPPED], true);
            $conflicts = [];

            foreach ($one->waits_for as $before) {
                $first = $initiatives->get($before);

                if ($first?->due_on !== null && $one->starts_on !== null && $one->starts_on->lessThanOrEqualTo($first->due_on)) {
                    $conflicts[] = Said::of('strategy_plans.roadmap.begins_too_early', ['first' => $first->name, 'day' => InSentence::day($first->due_on->toDateString())]);
                }

                if (($steps[$before]['state'] ?? null) === StrategyPlanStep::DROPPED) {
                    $conflicts[] = Said::of('strategy_plans.roadmap.waits_for_what_was_dropped', ['first' => (string) $first?->name]);
                }
            }

            return ['key' => $one->key, 'order' => $rank[$one->key] ?? 0, 'is_late' => ! $isOver && $one->due_on !== null && $one->due_on->toDateString() < $today, 'conflicts' => $conflicts];
        })->all();
    }
}
