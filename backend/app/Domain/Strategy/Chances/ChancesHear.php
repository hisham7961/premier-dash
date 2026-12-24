<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Chances\Finders\Sign;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** What a change elsewhere means here: what is known of the open ones is worked out anew, and two parties that are one have one opportunity. */
final readonly class ChancesHear implements HearsOfAChange
{
    /** @param  Closure(int): void  $workOutAgain  puts one company into the queue */
    public function __construct(private Closure $workOutAgain) {}

    public function changed(LegalEntity $company, Change $change): void
    {
        if ($change->kind === Change::PARTY && $change->recordId !== null) {
            $this->follow((int) $company->id, $change->recordId, $change->about);
        }

        if (! in_array($change->kind, [Change::PROFILE, Change::LAW, Change::EVIDENCE, Change::PARTY], true)) {
            return;
        }

        $open = StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereIn('stage', StrategyOpportunity::OPEN);
        $touched = $change->kind === Change::LAW ? $open->get(['id', 'legal_entity_id', 'country'])->filter(static fn (StrategyOpportunity $one): bool => $change->mayTouch($one->country ?? $company->country_code))->modelKeys() : null;

        if ($touched !== [] && StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereIn('stage', StrategyOpportunity::OPEN)
            ->when($touched, static fn (Builder $any, array $ids): Builder => $any->whereKey($ids))->update(['worked_at' => null]) > 0) {
            ($this->workOutAgain)((int) $company->id);
        }
    }

    /** @param  list<string>  $about */
    private function follow(int $company, int $goes, array $about): void
    {
        $stays = array_values(array_filter(array_map(static fn (string $one): int => str_starts_with($one, 'party:') ? (int) substr($one, 6) : 0, $about)))[0] ?? null;

        if ($stays === null) {
            return;
        }

        DB::transaction(static function () use ($company, $goes, $stays): void {
            foreach (StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('subject', 'party:'.$goes)->orderBy('id')->lockForUpdate()->get() as $one) {
                $key = Sign::keyOf($company, (string) $one->idea, 'party:'.$stays);
                $other = StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('key', $key)->lockForUpdate()->first();

                if ($other === null) {
                    $one->forceFill(['key' => $key, 'subject' => 'party:'.$stays, 'party_id' => $stays])->save();

                    continue;
                }

                // The one that came further is the one that goes on.
                [$kept, $joined] = array_search($one->stage, StrategyOpportunity::STAGES, true) > array_search($other->stage, StrategyOpportunity::STAGES, true) && in_array($one->stage, StrategyOpportunity::OPEN, true) ? [$one, $other] : [$other, $one];

                if ($joined->joined_to_id !== null || $kept->joined_to_id !== null || $joined->moves()->whateverItNeeds()->where('state', StrategyOpportunityMove::WAITING)->exists()) {
                    continue;
                }

                $joined->moves()->create([
                    'legal_entity_id' => $company, 'round' => $joined->round, 'kind' => StrategyOpportunityMove::STEP, 'from_stage' => $joined->stage, 'to_stage' => StrategyOpportunity::REJECTED,
                    'state' => StrategyOpportunityMove::MADE, 'said' => Said::of('strategy_chances.joined', ['title' => $kept->titled])->toKept(), 'needs' => $kept->needs,
                ]);
                $joined->forceFill(['stage' => StrategyOpportunity::REJECTED, 'joined_to_id' => $kept->id, 'closed_at' => now(), 'revision' => $joined->revision + 1])->save();
                // Whatever was joined to it before goes along.
                StrategyOpportunity::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('joined_to_id', $joined->id)->update(['joined_to_id' => $kept->id]);
                $kept->forceFill(['party_id' => $stays])->save();
            }
        });
    }
}
