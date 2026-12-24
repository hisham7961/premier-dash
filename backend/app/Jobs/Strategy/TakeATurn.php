<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Officer\Rounds;
use App\Models\StrategyOfficerStep;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One turn of one part of the strategic center, for one company.
 *
 * Tried once here. One that failed is queued again by the next look at what is due, and `work_turns` counts
 * how often. It carries names and numbers of rows, and nothing the company says about itself.
 */
final class TakeATurn implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    /** Longer than a part may take before it stops by itself, and shorter than its worker waits. */
    public int $timeout = 840;

    /** @param  string  $lane  the queue its part asks for, `strategy` or `research` */
    public function __construct(public readonly int $entityId, public readonly string $name, public readonly string $slot, string $lane = 'strategy')
    {
        $this->onQueue($lane === 'research' ? 'research' : 'strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-turn:{$this->entityId}:{$this->name}:{$this->slot}";
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(Rounds $rounds): void
    {
        self::go($this->entityId, $rounds->work($this->entityId, $this->name, $this->slot));
    }

    /** Queue the step the officer of a company takes next, where there is one. */
    public static function go(int $entityId, ?StrategyOfficerStep $next): bool
    {
        if ($next !== null) {
            self::dispatch($entityId, $next->part, $next->slot, $next->queue);
        }

        return $next !== null;
    }

    public function failed(?Throwable $e): void
    {
        app(Rounds::class)->wasCutOff($this->entityId, $this->name, $this->slot);
    }
}
