<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Jobs\Contracts\LegalWork;
use App\Models\ClosingPeriod;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Look again at one signed close, and return it to review if its figures have moved.
 *
 * Odoo is where the books are kept, and nothing here can stop an entry being posted into a month
 * somebody signed. The period says so the moment it is opened; this is what makes the list of
 * periods say so too, without anybody opening it.
 */
class RecheckApprovedClose implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [300];

    public int $timeout = 300;

    public function __construct(public readonly int $closingPeriodId, public readonly int $companyId)
    {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'closing-recheck:'.$this->closingPeriodId;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(CompanyContext $companies, ClosingWorkspace $workspace): void
    {
        // The queue runs as nobody. The company is the one the period was signed for, and it is the
        // only one this looks at.
        $companies->runOver([$this->companyId], function () use ($workspace): void {
            $period = ClosingPeriod::query()->find($this->closingPeriodId);

            if ($period instanceof ClosingPeriod) {
                $workspace->lapse($period);
            }
        });
    }

    /** The period still says so itself the moment somebody opens it. Only the list may be behind. */
    public function failed(?Throwable $e): void
    {
        Log::warning('legal.signed_close_not_looked_at_again', [
            'closing_period_id' => $this->closingPeriodId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
