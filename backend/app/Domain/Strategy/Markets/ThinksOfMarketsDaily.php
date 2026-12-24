<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** Once a day, what was written down and seen since the day before: new markets worth a look, and gaps. */
final readonly class ThinksOfMarketsDaily implements TakesATurn
{
    public function __construct(private MarketsAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.markets.think';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 5 ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $told = $this->work->think($this->knowledge->of($turn->company), $turn);

        return new TurnTold(match (true) {
            ! $turn->isStillWanted() => TurnTold::PARTLY, array_sum($told) === 0 => TurnTold::NOTHING, default => TurnTold::DONE,
        }, [Said::of('strategy_markets.turn.thought', ['markets' => $told['drawn'] + $told['suggested'], 'gaps' => $told['gaps']])], [], $told);
    }
}
