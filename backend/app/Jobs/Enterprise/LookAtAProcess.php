<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\LegalEntity;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Reads the steps of one process of one company over some days, when there are too many for a page. Nothing is asked outside. */
final class LookAtAProcess implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $company, public readonly string $process, public readonly string $from, public readonly string $to)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return implode('|', [$this->company, $this->process, $this->from, $this->to]);
    }

    public function handle(EnterpriseSwitch $center, InsideOneCompany $inside, Looks $looks): void
    {
        if ($center->worksFor($this->company)) {
            $inside->run($this->company, fn () => $looks->workOff(LegalEntity::query()->findOrFail($this->company), $this->process, $this->from, $this->to));
        }
    }

    public function failed(?Throwable $why): void
    {
        Looks::broke($this->company, $this->process, $this->from, $this->to);
        Log::warning('The steps of a process were not read to their end.', ['legal_entity_id' => $this->company, 'why' => $why === null ? null : $why::class]);
    }
}
