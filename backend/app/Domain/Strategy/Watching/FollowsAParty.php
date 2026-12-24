<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyFind;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Illuminate\Support\Facades\DB;

/**
 * Two parties of the book became one: what was found and what is followed of the one that went belongs to the one that stayed.
 *
 * A find that still named the one that went could not be decided any more, and a page that is followed would tell of
 * somebody who does not count.
 */
final readonly class FollowsAParty
{
    public function __construct(private PartyBook $parties) {}

    /** @return int how many rows name the one that stayed now */
    public function follow(Knowledge $who, int $went): int
    {
        return DB::transaction(function () use ($who, $went): int {
            $stayed = $this->parties->whoItIsNow($who, $went);

            return $stayed === $went ? 0 : array_sum(array_map(
                static fn (string $kept): int => $kept::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('strategy_party_id', $went)->update(['strategy_party_id' => $stayed]),
                [StrategyFind::class, StrategyWatchlist::class, StrategyWatchItem::class],
            ));
        });
    }
}
