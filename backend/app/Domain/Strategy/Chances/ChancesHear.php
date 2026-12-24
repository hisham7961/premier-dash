<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** What a change elsewhere means here: what is known of the open ones is worked out anew. */
final readonly class ChancesHear implements HearsOfAChange
{
    /** @param  Closure(int): void  $workOutAgain  puts one company into the queue */
    public function __construct(private Closure $workOutAgain) {}

    public function changed(LegalEntity $company, Change $change): void
    {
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
}
