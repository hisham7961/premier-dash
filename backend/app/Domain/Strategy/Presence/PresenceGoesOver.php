<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyMention;
use App\Models\StrategyPresencePlace;

/** The sites and channels of the party that went are of the one that stayed, and so is what was written there about us. One address is one row of a company already. */
final readonly class PresenceGoesOver implements KeepsRowsOfAParty
{
    public static function answersFor(): array
    {
        return ['strategy_presence_places.strategy_party_id', 'strategy_mentions.strategy_party_id'];
    }

    public function goesOver(Knowledge $who, int $went, int $stayed): int
    {
        return array_sum(array_map(
            static fn (string $kept): int => $kept::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('strategy_party_id', $went)->update(['strategy_party_id' => $stayed]),
            [StrategyPresencePlace::class, StrategyMention::class],
        ));
    }
}
