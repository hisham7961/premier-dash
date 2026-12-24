<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** Looks again at every plan in force once a week, and writes a draft where something it rests on has changed. */
final readonly class ReviewsPlansWeekly implements TakesATurn
{
    public function __construct(private PlansAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.plans.review';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 7 ? $now->format("o-\WW") : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $told = $this->work->review($who, $turn);
        $isWeighed = $turn->isStillWanted() && $this->work->weigh($who);

        return new TurnTold(match (true) {
            isset($told['left']) || ! $turn->isStillWanted() => TurnTold::PARTLY, $told['plans'] === 0 && ! isset($told['failed']) && ! $isWeighed => TurnTold::NOTHING, default => TurnTold::DONE,
        }, [Said::of('strategy_plans.turns.reviewed', ['plans' => $told['plans'], 'open' => $told['open'], 'drafts' => $told['drafts']])], [
            ...(isset($told['left']) ? [Said::of('strategy_plans.turns.left')] : []), ...(isset($told['failed']) ? [Said::of('strategy_plans.turns.failed', ['count' => $told['failed']])] : []),
        ], [...$told, 'health' => $isWeighed ? 1 : 0]);
    }
}
