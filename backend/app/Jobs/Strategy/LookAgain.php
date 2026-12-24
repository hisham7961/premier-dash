<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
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

    public function handle(Turns $turns, WatchVisits $visits, CompanyKnowledge $knowledge): void
    {
        $turns->workFor($this->entityId, function ($company) use ($visits, $knowledge): void {
            $item = StrategyWatchItem::query()->whateverItNeeds()->with('watchlist')->find($this->itemId);

            if ($item !== null) {
                $visits->visit($item, $knowledge->of($company), User::query()->find($this->userId));
            }
        }, $this->userId);
    }

    /** Its turn comes as it would have come without this. */
    public function failed(?Throwable $e): void {}
}
