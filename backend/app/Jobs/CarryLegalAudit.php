<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Audit\HistoricalAudit;
use App\Domain\Support\ReadOnce;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalAuditRun;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Carry an audit of the past to its end, period by period, a couple of minutes at a time.
 *
 * It works for a while, puts itself back on the queue and goes on, so that a company formed ten years ago
 * does not hold a worker from everybody else. Each period is settled for good as it is reached, with the
 * time it took, which is how whoever waits is told how much is left.
 */
class CarryLegalAudit implements LegalWork, ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> It goes on where it stopped with a job of its own, so the queue never repeats one. */
    public array $backoff = [];

    /** Far above what one period may take, so none is cut off half-way. */
    public int $timeout = 900;

    private const WORK_SECONDS = 120;

    public function __construct(public readonly int $legalEntityId, public readonly int $runId)
    {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-audit:'.$this->runId;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(LegalEntityContext $context, CompanyContext $companies, HistoricalAudit $audit): void
    {
        // The queue runs as nobody: held to the entity whose run it is, and to the companies that were its
        // own when somebody who held them all asked for it.
        $context->runOnly($this->legalEntityId, function () use ($companies, $audit): void {
            $run = LegalAuditRun::query()->find($this->runId);

            if ($run instanceof LegalAuditRun && $run->isCarried() && $companies->runOver($run->companyIds(), fn (): bool => $this->isGoingOn($run, $audit))) {
                self::dispatch($this->legalEntityId, $this->runId);
            }
        });
    }

    /** One that was killed says so on its run. Whoever may open an audit may have it go on from there. */
    public function failed(?Throwable $exception): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, function (): void {
            LegalAuditRun::query()->whereKey($this->runId)->where('state', LegalAuditRun::OPEN)->update(['stopped_at' => now()]);
        });

        Log::warning('audit.past_run_cut_off', [
            'run_id' => $this->runId,
            'legal_entity_id' => $this->legalEntityId,
            'exception' => $exception === null ? null : $exception::class,
        ]);
    }

    /** Whether something is left after this turn. */
    private function isGoingOn(LegalAuditRun $run, HistoricalAudit $audit): bool
    {
        $until = now()->addSeconds(self::WORK_SECONDS);

        do {
            // The law of a place and whose books are whose are asked for again and again within one period.
            $pass = ReadOnce::during(static fn (): array => $audit->advance($run, 1));
            $isOpen = $pass['periods_settled'] > 0 && ! $pass['complete'];
        } while ($isOpen && now()->lessThan($until));

        return $isOpen;
    }
}
