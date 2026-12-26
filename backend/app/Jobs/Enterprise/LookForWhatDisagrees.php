<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Trust\LooksAround;
use App\Domain\Strategy\Center\InsideOneCompany;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Looks whether what the sources of one company told contradicts, changed its shape or is far from what is usual. */
final class LookForWhatDisagrees implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 120;

    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $company)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->company;
    }

    public function handle(EnterpriseSwitch $center, InsideOneCompany $inside, LooksAround $looks): void
    {
        // Turned off or stopped while this waited: nothing is looked at.
        if ($center->worksFor($this->company)) {
            $inside->run($this->company, fn () => $looks->in($this->company));
        }
    }

    public function failed(?Throwable $why): void
    {
        // What was found stands, and the next hour looks at all of it again.
        Log::warning('Looking for what disagrees did not end.', ['legal_entity_id' => $this->company, 'why' => $why === null ? null : $why::class]);
    }
}
