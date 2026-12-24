<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Chances\ChancePages;
use App\Domain\Strategy\Chances\ChanceWords;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunity;
use App\Models\User;

/** The opportunities of one company, and how far each has come. */
final class StrategyOpportunitiesTool extends StrategyTool
{
    public function key(): string
    {
        return 'strategy_opportunities';
    }

    public function purpose(): string
    {
        return 'The opportunities of the company with the stage of each, what comes next and until when. Found is not chosen, and approved is not carried out: tell the stage as it is.';
    }

    protected function takes(): array
    {
        return ['stage' => ['type' => 'string', 'enum' => StrategyOpportunity::STAGES, 'description' => 'Only those of one stage. All open ones if it is left out.']];
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $stage = self::choice($arguments, 'stage', StrategyOpportunity::STAGES);
        $all = self::seen($lines, static fn () => StrategyOpportunity::query()->whereNull('joined_to_id')->when($stage !== null, static fn ($some) => $some->where('stage', $stage))->when($stage === null, static fn ($some) => $some->whereIn('stage', StrategyOpportunity::OPEN)));
        $lines->count('opportunities', (clone $all)->count());

        foreach ($lines->first($all->orderByDesc('last_seen_on')->orderByDesc('id'), StrategyLines::MOST) as $one) {
            $lines->add($one->titled, $one->next_step ?? Said::of('strategy_chances.types.'.$one->type), match ($one->stage) {
                StrategyOpportunity::APPROVED, StrategyOpportunity::IN_PROGRESS => Kinds::APPROVED,
                StrategyOpportunity::COMPLETED => Kinds::CARRIED_OUT,
                StrategyOpportunity::LEARNED => Kinds::MEASURED,
                // It may have been given up as well as completed; its state says that somebody looks back at it.
                StrategyOpportunity::OUTCOME_REVIEW, StrategyOpportunity::ABANDONED => null,
                default => Kinds::SUGGESTION,
            }, ChanceWords::of('stages', $one->stage), ($one->next_step_on ?? $one->last_seen_on)?->toDateString(), ChancePages::one($one), ['opportunity', (int) $one->id]);
        }
    }
}
