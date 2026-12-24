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

/** Reads every key result that an engine measures, once a span of it is over. */
final readonly class ReadsPlansDaily implements TakesATurn
{
    public function __construct(private PlansAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.plans.read';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 6 ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $told = $this->work->read($this->knowledge->of($turn->company), $turn);

        return new TurnTold(match (true) {
            isset($told['left']) => TurnTold::PARTLY, $told['read'] === 0 && ! isset($told['failed']) => TurnTold::NOTHING, default => TurnTold::DONE,
        }, [Said::of('strategy_plans.turns.read', ['count' => $told['read'] - $told['unknown']])], [
            ...($told['unknown'] === 0 ? [] : [Said::of('strategy_plans.turns.unknown', ['count' => $told['unknown']])]),
            ...(isset($told['left']) ? [Said::of('strategy_plans.turns.left')] : []),
            ...(isset($told['failed']) ? [Said::of('strategy_plans.turns.failed', ['count' => $told['failed']])] : []),
        ], $told);
    }
}
