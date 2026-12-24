<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\Permissions;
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

    /** @param  int|null  $askedBy  who asked for it, or null where it follows from a change */
    public function __construct(public readonly int $entityId, public readonly ?int $askedBy = null)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-match-again:{$this->entityId}:".($this->askedBy ?? 'changed');
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    /** What a person asked for is done at once, while they may still ask for it. What follows from a change takes its place in the day of the adviser. */
    public function handle(Turns $turns, Rounds $rounds, MatchesFindsAgain $again): void
    {
        if ($this->askedBy === null) {
            TakeATurn::go($this->entityId, $rounds->afterAChange($this->entityId, MatchesFindsAgain::NAME));

            return;
        }

        $turns->workFor($this->entityId, static fn ($company) => $again->take(new Turn($company, 'asked', now()->addMinutes(9)->toDateTimeImmutable())), $this->askedBy, Permissions::STRATEGY_EVALUATE_SOURCES);
    }

    /** Nothing is left half done: each find was written by itself, and the next version of the profile begins again. */
    public function failed(?Throwable $e): void {}
}
