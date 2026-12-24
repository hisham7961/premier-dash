<?php

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\Scopes\NeedsScope;
use App\Models\StrategyDecision;
use App\Models\User;

/** A decision can hang on an objective or a piece of work of a plan. */
final readonly class DecisionsOnAPlan implements HangsOnAPlan
{
    public function kind(): string
    {
        return BoardTold::DECISION;
    }

    public function model(): string
    {
        return StrategyDecision::class;
    }

    public function tell(Knowledge $who, array $ids, User $reader): array
    {
        return NeedsScope::openTo(StrategyDecision::query(), $reader, [(int) $who->company->id])->whereKey($ids)->get()
            ->mapWithKeys(static fn (StrategyDecision $one): array => [(int) $one->id => self::told($one)])->all();
    }

    public static function told(StrategyDecision $one): Found
    {
        return new Found(BoardTold::DECISION, (int) $one->id, BoardTold::titleOf($one)[$one->language ?? 'en'], BoardPages::decision($one), Said::of('strategy_board.states.'.$one->state));
    }
}
