<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Reconcile\Reconciling;
use App\Domain\Strategy\Center\InsideOneCompany;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Ties what came in for one company to what it belongs to, and says where two sides do not agree. */
final class TieWhatFollows implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 120;

    public int $timeout = 1500;

    public int $uniqueFor = 3600;

    public bool $failOnTimeout = true;

    /**
     * @param  ?int  $days  everything of so many days again; without it only what came in since the last look
     * @param  list<int>  $things  only the days of these orders, after somebody said which of them are one
     */
    public function __construct(public readonly int $company, public readonly ?int $days = null, public readonly array $things = [])
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->company.'|'.($this->days ?? 'new').'|'.md5(implode(',', $this->things));
    }

    public function handle(EnterpriseSwitch $center, InsideOneCompany $inside, Reconciling $work): void
    {
        if ($center->worksFor($this->company)) {
            $inside->run($this->company, fn () => $this->days === null && $this->things === [] ? $work->whatIsNew($this->company) : $work->again($this->company, $this->days ?? 0, $this->things));
        }
    }

    public function failed(?Throwable $why): void
    {
        // Every span is a transaction of its own and the last look stands as it was: the next one goes over the same days.
        Log::warning('Tying what follows from what did not end.', ['legal_entity_id' => $this->company, 'why' => $why === null ? null : $why::class]);
    }
}
