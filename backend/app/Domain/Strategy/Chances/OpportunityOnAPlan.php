<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyOpportunity;
use App\Models\User;

/** An opportunity hangs on a theme, an objective or a piece of work of a plan. */
final readonly class OpportunityOnAPlan implements HangsOnAPlan
{
    public function kind(): string
    {
        return 'chances.opportunity';
    }

    public function model(): string
    {
        return StrategyOpportunity::class;
    }

    public function tell(Knowledge $who, array $ids, User $reader): array
    {
        return StrategyOpportunity::query()->where('legal_entity_id', $who->company->id)->whereKey($ids)->get()
            ->mapWithKeys(static fn (StrategyOpportunity $one): array => [(int) $one->id => ChancesTold::found($one)])->all();
    }
}
