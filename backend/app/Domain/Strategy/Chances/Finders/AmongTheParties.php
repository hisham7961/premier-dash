<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances\Finders;

use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use Carbon\CarbonImmutable;

/**
 * Those a person has confirmed as somebody we could work with: who buys, carries, makes or supplies. A suggestion
 * nobody looked at is no opportunity yet, and nobody is written to from here.
 */
final class AmongTheParties implements Finder
{
    private const ROLES = [
        PartyRole::PARTNER => ['idea' => 'work_with_a_partner', 'type' => ChanceType::PARTNER, 'scope' => 'company'],
        PartyRole::DISTRIBUTOR => ['idea' => 'reach_through', 'type' => ChanceType::DISTRIBUTION, 'scope' => 'channel'],
        PartyRole::RESELLER => ['idea' => 'reach_through', 'type' => ChanceType::DISTRIBUTION, 'scope' => 'channel'],
        PartyRole::MARKETPLACE => ['idea' => 'reach_through', 'type' => ChanceType::DISTRIBUTION, 'scope' => 'channel'],
        PartyRole::SUPPLIER => ['idea' => 'buy_from', 'type' => ChanceType::SUPPLIER, 'scope' => 'supplier'],
        PartyRole::MANUFACTURER => ['idea' => 'buy_from', 'type' => ChanceType::SUPPLIER, 'scope' => 'supplier'],
    ];

    public function questions(Knowledge $who): array
    {
        return ['confirmed_parties' => []];
    }

    public function ask(string $question, Knowledge $who, CarbonImmutable $today, ?string $since): Answer
    {
        $signs = [];

        $parties = StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyParty::CONFIRMED)
            ->with(['roles' => static fn ($roles) => $roles->whateverItNeeds()->whereIn('role', array_keys(self::ROLES))->orderBy('id')])->orderBy('id');

        foreach ($parties->lazyById(200) as $party) {
            foreach ($party->roles as $role) {
                $signs[] = self::sign($party, $role, $today);
            }
        }

        return Answer::of($signs, $today->toDateString());
    }

    private static function sign(StrategyParty $party, StrategyPartyRole $role, CarbonImmutable $today): Sign
    {
        $of = self::ROLES[$role->role];
        $name = ['en' => $party->name ?? $party->name_ar, 'ar' => $party->name_ar ?? $party->name];
        $in = static fn (string $line, array $with = []): array => ['en' => ($said = Said::of('strategy_chances.'.$line, $with))->in('en'), 'ar' => $said->in('ar')];
        $as = $in('roles.'.$role->role);

        return new Sign(
            'confirmed_parties', $of['type'], $of['scope'], $of['idea'], 'party:'.$party->id, $in('ideas.'.$of['idea'], ['name' => $name]),
            $in('party.titled', ['name' => $name, 'role' => $as]), $in('party.told', ['name' => $name, 'role' => $as]), $in('party.method'),
            days: [($on = $party->decided_at?->setTimezone($today->getTimezone())->toDateString() ?? $today->toDateString()), $on], country: $role->market, partyId: (int) $party->id,
            needs: array_values(array_unique([...$party->needs, ...$role->needs])), firstStep: Said::of('strategy_chances.first_steps.'.$of['idea']),
        );
    }
}
