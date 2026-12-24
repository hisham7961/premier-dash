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

        // Once, as of when all that was kept of the other came over: a paper written in between was written of one of them only.
        if (StrategyParty::query()->whateverItNeeds()->whereKey($went)->whereNull('went_over_at')->exists()) {
            self::all($company)->where('party_id', $stayed)->update(['party_joined_at' => now()]);
        }

        return $rows;
    }

    /**
     * The one that came further is the one that goes on, and only one that is still being prepared goes into it. What
     * somebody agreed to, asked for, began, turned down or closed stands as it was decided: both stay, and a person is
     * asked which of them goes on.
     */
    private static function join(StrategyOpportunity $one, StrategyOpportunity $other): void
    {
        if ($one->joined_to_id !== null || $other->joined_to_id !== null) {
            return;
        }

        $isOpen = static fn (StrategyOpportunity $its): bool => in_array($its->stage, StrategyOpportunity::OPEN, true);
        [$kept, $joined] = $isOpen($one) && array_search($one->stage, StrategyOpportunity::STAGES, true) > array_search($other->stage, StrategyOpportunity::STAGES, true) ? [$one, $other] : [$other, $one];

        if ($isOpen($one) && ! $isOpen($other)) {
            self::changePlaces($one, $other);
        }

        if (! $isOpen($kept) || ! in_array($joined->stage, StrategyOpportunity::IN_PREPARATION, true) || $joined->moves()->whateverItNeeds()->where('state', StrategyOpportunityMove::WAITING)->exists()) {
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

    /** What is found of the party from here on is told of the one that is open, and not of the one that is closed. */
    private static function changePlaces(StrategyOpportunity $open, StrategyOpportunity $closed): void
    {
        [$ofOpen, $ofClosed] = [$open->only(['key', 'subject']), $closed->only(['key', 'subject'])];
        // One key stands once, so neither has the other's for a moment.
        $closed->forceFill(['key' => hash('sha256', 'changes places: '.$closed->id)])->save();
        $open->forceFill($ofClosed)->save();
        $closed->forceFill($ofOpen)->save();
    }

    /** @return Builder<StrategyOpportunity> */
    private static function all(int $company): Builder
    {
        return StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company);
    }
}
