<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Board\LooksAtDecisionsAgain;
use App\Domain\Strategy\Officer\Rounds;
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

    public function handle(Rounds $rounds): void
    {
        TakeATurn::go($this->entityId, $rounds->afterAChange($this->entityId, LooksAtDecisionsAgain::NAME));
    }

    /** The turn of the next morning looks at all of them again. */
    public function failed(?Throwable $e): void {}
}
