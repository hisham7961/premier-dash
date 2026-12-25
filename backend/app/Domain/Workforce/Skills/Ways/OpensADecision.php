<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Strategy\Board\DecisionDesk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Models\StrategyDecision;

/** A question put before the people who decide, as a draft on their board. Nothing is decided by it. */
final readonly class OpensADecision extends ForOneCompany
{
    public function takes(): array
    {
        return ['question' => Fields::words(300, 5), 'kind' => Fields::oneOf(StrategyDecision::KINDS), 'why' => Fields::words(4000), 'decide_by' => Fields::day()];
    }

    public function requires(): array
    {
        return ['question', 'kind'];
    }

    protected function leave(Knowledge $who, SkillCall $call, Reading $reading, Part $part): array
    {
        [$decision, $problems] = app(DecisionDesk::class)->open($who, ['language' => $reading->language] + array_intersect_key($call->input, $this->takes()), $call->for->user);

        if ($decision === null) {
            return $problems;
        }

        $reading->made('strategy_decision', (int) $decision->id);
        $reading->source('strategy_decision', (int) $decision->id, $call->input['question']);

        return [];
    }
}
