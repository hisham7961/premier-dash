<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Discovery\FindsDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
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

    public function __construct(public readonly int $entityId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-match-again:{$this->entityId}";
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(Turns $turns, FindsDesk $finds, CompanyKnowledge $knowledge): void
    {
        $turns->workFor($this->entityId, static fn ($company): int => $finds->matchAgain($knowledge->of($company)));
    }

    /** Nothing is left half done: each find was written by itself, and the next version of the profile begins again. */
    public function failed(?Throwable $e): void {}
}
