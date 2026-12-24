<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyParty;
use Illuminate\Database\Eloquent\Builder;

/** Two parties that are one have one opportunity, and a paper written about either of them says that it is of before. */
final readonly class OpportunitiesGoOver implements KeepsRowsOfAParty
{
    public static function answersFor(): array
    {
        return ['strategy_opportunities.party_id'];
    }

    public function goesOver(Knowledge $who, int $went, int $stayed): int
    {
        $company = (int) $who->company->id;
        $rows = self::all($company)->where('party_id', $went)->count();

        foreach (self::all($company)->where('subject', 'party:'.$went)->orderBy('id')->lockForUpdate()->get() as $one) {
            $key = Sign::keyOf($company, (string) $one->idea, 'party:'.$stayed);
            $other = self::all($company)->where('key', $key)->lockForUpdate()->first();

            $other === null
                ? $one->forceFill(['key' => $key, 'subject' => 'party:'.$stayed])->save()
                : self::join($one, $other);
        }

        self::all($company)->where('party_id', $went)->update(['party_id' => $stayed]);

        // As of when they were joined, so that a second time it is no other moment.
        $on = StrategyParty::query()->whateverItNeeds()->whereKey($went)->first()?->decided_at?->utc();
        self::all($company)->where('party_id', $stayed)->where(static fn (Builder $any): Builder => $any->whereNull('party_joined_at')->orWhere('party_joined_at', '<', $on))->update(['party_joined_at' => $on]);

        return $rows;
    }

    /** The one that came further is the one that goes on. Where an answer is waited for both go on until it is given. */
    private static function join(StrategyOpportunity $one, StrategyOpportunity $other): void
    {
        [$kept, $joined] = array_search($one->stage, StrategyOpportunity::STAGES, true) > array_search($other->stage, StrategyOpportunity::STAGES, true) && in_array($one->stage, StrategyOpportunity::OPEN, true) ? [$one, $other] : [$other, $one];

        if ($joined->joined_to_id !== null || $kept->joined_to_id !== null || $joined->moves()->whateverItNeeds()->where('state', StrategyOpportunityMove::WAITING)->exists()) {
            return;
        }

        $joined->moves()->create([
            'legal_entity_id' => $joined->legal_entity_id, 'round' => $joined->round, 'kind' => StrategyOpportunityMove::STEP, 'from_stage' => $joined->stage, 'to_stage' => StrategyOpportunity::REJECTED,
            'state' => StrategyOpportunityMove::MADE, 'said' => Said::of('strategy_chances.joined', ['title' => $kept->titled])->toKept(), 'needs' => $kept->needs,
        ]);
        $joined->forceFill(['stage' => StrategyOpportunity::REJECTED, 'joined_to_id' => $kept->id, 'closed_at' => now(), 'revision' => $joined->revision + 1])->save();
        // Whatever was joined to it before goes along.
        self::all((int) $joined->legal_entity_id)->where('joined_to_id', $joined->id)->update(['joined_to_id' => $kept->id]);
    }

    /** @return Builder<StrategyOpportunity> */
    private static function all(int $company): Builder
    {
        return StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company);
    }
}
