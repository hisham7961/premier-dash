<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Center\AfterAChange;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Models\StrategyDecision;
use Throwable;

/** Asks of every decision that waits or is carried out whether what it rests on still stands. */
final readonly class LooksAtDecisionsAgain implements TakesATurn
{
    use AfterAChange;

    public const NAME = 'strategy.board.again';

    public function __construct(private DecisionDesk $desk) {}

    public function take(Turn $turn): TurnTold
    {
        $looked = 0;

        foreach (StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $turn->company->id)
            ->whereIn('state', [StrategyDecision::AWAITING_APPROVAL, StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS])->orderBy('id')->get() as $one) {
            if (! $turn->hasTimeLeft()) {
                break;
            }

            try {
                $this->desk->lookAgain($one);
                $looked++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return self::told($turn, $looked);
    }
}
