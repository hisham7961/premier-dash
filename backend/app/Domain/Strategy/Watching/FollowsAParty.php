<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyFind;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;

/**
 * What was found and what is followed of the party that went belongs to the one that stayed.
 *
 * A find that still named the one that went could not be decided any more, and a page that is followed would tell of
 * somebody who does not count.
 */
final readonly class FollowsAParty implements KeepsRowsOfAParty
{
    public static function answersFor(): array
    {
        return ['strategy_finds.strategy_party_id', 'strategy_watchlists.strategy_party_id', 'strategy_watch_items.strategy_party_id'];
    }

    public function goesOver(Knowledge $who, int $went, int $stayed): int
    {
        return array_sum(array_map(
            static fn (string $kept): int => $kept::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('strategy_party_id', $went)->update(['strategy_party_id' => $stayed]),
            [StrategyFind::class, StrategyWatchlist::class, StrategyWatchItem::class],
        ));
    }
}
