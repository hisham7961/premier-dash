<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Chances\WeighsChancesAgain;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Officer\Rounds;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** After the profile, the law or evidence changed: what is known of the open opportunities is worked out anew. */
final class WorkOutChancesAgain implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [120];

    public int $timeout = 600;

    public function __construct(public readonly int $entityId, public readonly bool $isAskedFor = false)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-chances-again:{$this->entityId}:".($this->isAskedFor ? 'asked' : 'changed');
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    /** What a person asked for is done at once. What only follows from a change takes its place in the day of the adviser. */
    public function handle(Turns $turns, Rounds $rounds, WeighsChancesAgain $again): void
    {
        if (! $this->isAskedFor) {
            TakeATurn::go($this->entityId, $rounds->afterAChange($this->entityId, WeighsChancesAgain::NAME));

            return;
        }

        $turns->workFor($this->entityId, static fn ($company) => $again->take(new Turn($company, 'asked', now()->addMinutes(9)->toDateTimeImmutable())));
    }

    /** Whatever is left is worked out by the next look of the day. */
    public function failed(?Throwable $e): void {}
}
