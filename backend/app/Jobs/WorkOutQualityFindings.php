<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Quality\KeptFindings;
use App\Models\OdooConnection;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Works out what the checks that read whole tables find in one Odoo account, after a reading that changed
 * something or because somebody asked. Odoo is not contacted.
 */
final class WorkOutQualityFindings implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** One that finds another at work is put back, which counts as a try. */
    public int $tries = 20;

    public int $maxExceptions = 2;

    /** @var list<int> */
    public array $backoff = [60];

    public int $timeout = 600;

    /** @param  bool  $asked  somebody asked for it, so it is done although nothing changed */
    public function __construct(public readonly int $connectionId, public readonly bool $asked = false) {}

    /** One that somebody asked for does not wait behind one that is resting. */
    public function uniqueId(): string
    {
        return $this->connectionId.($this->asked ? ':asked' : '');
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->connectionId))->releaseAfter(60)->expireAfter($this->timeout + 60)];
    }

    public function handle(KeptFindings $kept, CompanyContext $context): void
    {
        if (! OdooConnection::query()->whereKey($this->connectionId)->exists()) {
            return;
        }

        try {
            foreach ($kept->sets($this->connectionId) as $companies) {
                $context->runOver($companies, fn () => $kept->workOut($this->connectionId, $companies, $this->asked));
            }
        } finally {
            $kept->ended($this->connectionId);
        }
    }

    /** Whoever looks next waits for the checks themselves, so nothing old is given out for long. */
    public function failed(?Throwable $e): void
    {
        Log::warning('quality.findings_not_worked_out', ['connection_id' => $this->connectionId, 'because' => $e === null ? null : $e::class]);
    }
}
