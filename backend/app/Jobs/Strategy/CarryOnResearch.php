<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyResearchRun;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Carries one run of research on, for one company, as nobody and inside that company alone.
 *
 * It stops by itself before its worker would stop it and puts itself back into the queue while something is left.
 * It carries two numbers and nothing of what is looked for.
 */
final class CarryOnResearch implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const MINUTES = 10;

    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    public int $timeout = 840;

    public function __construct(public readonly int $entityId, public readonly int $runId)
    {
        $this->onQueue('research');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-research:{$this->entityId}:{$this->runId}";
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(Turns $turns, ResearchRuns $runs, CompanyKnowledge $knowledge): void
    {
        $turns->workFor($this->entityId, function ($company) use ($runs, $knowledge): void {
            $run = StrategyResearchRun::query()->whateverItNeeds()->with('askedBy')->find($this->runId);

            // Whoever is at it goes on with it, and sends the next one.
            if ($run !== null && ! $runs->isBeingWorkedOn($run) && $runs->carryOn($run, $knowledge->of($company), now()->addMinutes(self::MINUTES))->state === StrategyResearchRun::RUNNING) {
                self::dispatch($this->entityId, $this->runId);
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        app(Turns::class)->workFor($this->entityId, function (): void {
            $run = StrategyResearchRun::query()->whateverItNeeds()->find($this->runId);

            if ($run !== null) {
                app(ResearchRuns::class)->wasCutOff($run);
            }
        });
    }
}
