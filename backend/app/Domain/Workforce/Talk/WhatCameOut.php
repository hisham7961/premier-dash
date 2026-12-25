<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Work\WorkResult;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOrder;

/**
 * What came out of pieces of work, as one reader may be told of it: the lines of the result that counts, with what they
 * rest on. It is read from the work each time and never copied into a message or into minutes. Of a result somebody may
 * not open they learn that there is one.
 */
final readonly class WhatCameOut
{
    /**
     * @param  list<int>  $orders
     * @return array<int, array{result: int|null, withheld: bool, lines: list<array{en: string, ar: string}>, sources: int, unknown: int, disagreements: list<array{en: string, ar: string}>, needs: list<string>, as_of: string|null, to: string|null}> by the number of the order; only where a result counts
     */
    public static function of(array $orders, User $reader): array
    {
        if ($orders === []) {
            return [];
        }

        $told = [];
        $open = WorkforceOrder::query()->seenBy($reader)->whereKey($orders)->pluck('plan_version', 'id');

        foreach (WorkforceDeliverable::query()->whateverItNeeds()->whereIn('order_id', $open->keys())->where('state', WorkforceDeliverable::PASSED)->orderBy('number')->get() as $one) {
            if ($one->plan_version !== $open[$one->order_id]) {
                continue;
            }

            $mayOpen = WhatItPointsTo::holds($reader, null, $one->needs);
            $result = $mayOpen ? $one->result() : null;
            $told[(int) $one->order_id] = [
                'result' => $mayOpen ? (int) $one->id : null, 'withheld' => ! $mayOpen, 'lines' => $result instanceof WorkResult ? $result->answer : [], 'sources' => count($result->sources ?? []), 'unknown' => count($result->unknown ?? []),
                'disagreements' => array_values(array_map(static fn (array $found): array => $found['words'], array_filter($result->findings ?? [], static fn (array $found): bool => str_starts_with((string) $found['key'], 'disagree.')))),
                'needs' => $mayOpen ? $one->needs : [], 'as_of' => $one->created_at?->toIso8601ZuluString(), 'to' => $mayOpen ? '/workforce/results/'.$one->id.'?office='.$one->office_id : null,
            ];
        }

        return $told;
    }

    /**
     * How each piece of work stands, whoever reads it: whether it is over, and by which result. Another mark says that
     * something else came out of it.
     *
     * @param  list<int>  $orders
     * @return array<int, array{0: bool, 1: int|null, 2: string|null}>
     */
    public static function marksOf(array $orders): array
    {
        if ($orders === []) {
            return [];
        }

        $counts = WorkforceDeliverable::query()->whateverItNeeds()->whereIn('order_id', $orders)->where('state', WorkforceDeliverable::PASSED)->orderBy('number')->get(['id', 'order_id', 'plan_version', 'digest'])
            ->keyBy(static fn (WorkforceDeliverable $one): string => $one->order_id.':'.$one->plan_version);

        return WorkforceOrder::query()->whateverItNeeds()->whereKey($orders)->get(['id', 'stage', 'plan_version'])->mapWithKeys(static function (WorkforceOrder $one) use ($counts): array {
            $result = $counts->get($one->id.':'.$one->plan_version);

            return [(int) $one->id => [$one->stage->isSettled(), $result === null ? null : (int) $result->id, $result?->digest]];
        })->all();
    }
}
