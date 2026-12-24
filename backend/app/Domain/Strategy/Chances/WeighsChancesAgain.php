<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Center\AfterAChange;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyOpportunity;
use Throwable;

/** Works out again what was marked, after something it rests on has changed. */
final readonly class WeighsChancesAgain implements TakesATurn
{
    use AfterAChange;

    public const NAME = 'strategy.chances.again';

    public function __construct(private ChanceScore $score, private CompanyKnowledge $knowledge, private EntityClock $clock) {}

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $looked = 0;

        foreach (StrategyOpportunity::query()->whateverItNeeds()->with('legalEntity')->where('legal_entity_id', $turn->company->id)->whereIn('stage', StrategyOpportunity::OPEN)->whereNull('worked_at')->lazyById(100) as $one) {
            if (! $turn->hasTimeLeft()) {
                break;
            }

            try {
                $this->score->assess($one, $who, $this->clock->today($turn->company));
                $looked++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return self::told($turn, $looked);
    }
}
