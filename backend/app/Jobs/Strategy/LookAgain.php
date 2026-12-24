<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Watching\WatchVisits;
use App\Models\StrategyWatchItem;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Looks at one followed thing because somebody does not want to wait for its turn. */
final class LookAgain implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public readonly int $entityId, public readonly int $itemId, public readonly int $userId)
    {
        $this->onQueue('research');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-look-again:{$this->itemId}";
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(WatchVisits $visits, CompanyKnowledge $knowledge, StrategySwitch $switch): void
    {
        app(LegalEntityContext::class)->runOnly($this->entityId, fn (): mixed => app(CompanyContext::class)->runOver(CompanyAuthority::companiesBehind($this->entityId), function () use ($visits, $knowledge, $switch): void {
            $item = StrategyWatchItem::query()->with(['watchlist', 'legalEntity'])->find($this->itemId);

            if ($item !== null && $switch->worksFor($item->legalEntity)) {
                $visits->visit($item, $knowledge->of($item->legalEntity), User::query()->find($this->userId));
            }
        }));
    }

    /** Its turn comes as it would have come without this. */
    public function failed(?Throwable $e): void {}
}
