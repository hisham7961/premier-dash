<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyResearchRun;
use Closure;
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

    public function handle(ResearchRuns $runs, CompanyKnowledge $knowledge, StrategySwitch $switch): void
    {
        $this->inside(function () use ($runs, $knowledge, $switch): void {
            $run = StrategyResearchRun::query()->with(['legalEntity', 'askedBy'])->find($this->runId);

            if ($run === null || ! $switch->worksFor($run->legalEntity)) {
                return;
            }

            $run = $runs->carryOn($run, $knowledge->of($run->legalEntity), now()->addMinutes(self::MINUTES));

            if ($run->state === StrategyResearchRun::RUNNING) {
                self::dispatch($this->entityId, $this->runId);
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        $this->inside(function (): void {
            $run = StrategyResearchRun::query()->find($this->runId);

            if ($run !== null) {
                app(ResearchRuns::class)->wasCutOff($run);
            }
        });
    }

    /** @param  Closure(): void  $work */
    private function inside(Closure $work): void
    {
        app(LegalEntityContext::class)->runOnly($this->entityId, fn (): mixed => app(CompanyContext::class)->runOver(CompanyAuthority::companiesBehind($this->entityId), $work));
    }
}
