<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Discovery\FindsDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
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

    public function handle(FindsDesk $finds, CompanyKnowledge $knowledge, StrategySwitch $switch): void
    {
        app(LegalEntityContext::class)->runOnly($this->entityId, fn (): mixed => app(CompanyContext::class)->runOver(CompanyAuthority::companiesBehind($this->entityId), function () use ($finds, $knowledge, $switch): void {
            $company = LegalEntity::query()->find($this->entityId);

            if ($company !== null && $switch->worksFor($company)) {
                $finds->matchAgain($knowledge->of($company));
            }
        }));
    }

    /** Nothing is left half done: each find was written by itself, and the next version of the profile begins again. */
    public function failed(?Throwable $e): void {}
}
