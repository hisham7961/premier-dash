<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Discovery\MatchesFindsAgain;
use App\Domain\Strategy\Officer\Rounds;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Holds everything nobody has decided about against what the profile of one company says now. It asks nobody outside. */
final class MatchFindsAgain implements ShouldBeUniqueUntilProcessing, ShouldQueue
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
        return "strategy-match-again:{$this->entityId}:".($this->isAskedFor ? 'asked' : 'changed');
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    /** What a person asked for is done at once. What only follows from a change takes its place in the day of the adviser. */
    public function handle(Turns $turns, Rounds $rounds, MatchesFindsAgain $again): void
    {
        if (! $this->isAskedFor) {
            TakeATurn::go($this->entityId, $rounds->afterAChange($this->entityId, MatchesFindsAgain::NAME));

            return;
        }

        $turns->workFor($this->entityId, static fn ($company) => $again->take(new Turn($company, 'asked', now()->addMinutes(9)->toDateTimeImmutable())));
    }

    /** Nothing is left half done: each find was written by itself, and the next version of the profile begins again. */
    public function failed(?Throwable $e): void {}
}
