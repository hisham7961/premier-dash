<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Models\StrategyDecision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Whoever has a decision in hand: somebody who is there and may open it today. */
final class Holder
{
    public static function may(?User $person, StrategyDecision $decision): bool
    {
        return $person !== null && $person->is_active && ! $person->trashed()
            && app(AuthorityCeiling::class)->ofTheirOwn(
                static fn (): bool => Packet::mayRead($person, (int) $decision->legal_entity_id, [Permissions::STRATEGY_VIEW, ...$decision->needs ?? []]),
            );
    }

    /**
     * Decisions that are given to somebody who is gone or may not open them any more. Nobody has those in hand.
     *
     * @param  Builder<StrategyDecision>  $among
     * @return list<int>
     */
    public static function lost(Builder $among): array
    {
        $given = $among->whereNotNull('holder_id')->get(['id', 'legal_entity_id', 'holder_id', 'needs']);
        $people = User::query()->whereKey($given->pluck('holder_id')->unique()->all())->get()->keyBy('id');
        $may = [];

        return $given->filter(static function (StrategyDecision $one) use ($people, &$may): bool {
            return ! ($may[$one->holder_id.json_encode($one->needs ?? [], JSON_THROW_ON_ERROR)] ??= self::may($people->get($one->holder_id), $one));
        })->map(static fn (StrategyDecision $one): int => (int) $one->id)->values()->all();
    }
}
