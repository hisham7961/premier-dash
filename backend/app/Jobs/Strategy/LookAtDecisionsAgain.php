<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Board\DecisionDesk;
use App\Domain\Strategy\Center\Turns;
use App\Models\StrategyDecision;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Asks whether what waits for a yes, or was given one, still rests on the same facts. */
final class LookAtDecisionsAgain implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 540;

    public function __construct(public readonly int $entityId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-decisions-again:{$this->entityId}";
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(Turns $turns, DecisionDesk $desk): void
    {
        $turns->workFor($this->entityId, static function ($company) use ($desk): void {
            StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $company->id)
                ->whereIn('state', [StrategyDecision::AWAITING_APPROVAL, StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS])->orderBy('id')->get()
                ->each(static function (StrategyDecision $one) use ($desk): void {
                    try {
                        $desk->lookAgain($one);
                    } catch (Throwable $e) {
                        report($e);
                    }
                });
        });
    }

    /** The turn of the next morning looks at all of them again. */
    public function failed(?Throwable $e): void {}
}
