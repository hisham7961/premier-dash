<?php

declare(strict_types=1);

namespace App\Jobs\Workforce;

use App\Domain\Workforce\Work\LeaseIsGone;
use App\Domain\Workforce\Work\RunCarrier;
use App\Domain\Workforce\Work\RunTurns;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One worker, one run: the one whose turn it is when the worker comes. It carries no number, so a job that is
 * delivered twice or comes late does no work twice; it finds the next run or none.
 */
final class CarryOutWork implements ShouldQueue
{
    use Queueable;

    /** A run is taken up by its lease. The job itself is not repeated. */
    public int $tries = 1;

    public int $timeout = 960;

    public bool $failOnTimeout = true;

    public function __construct()
    {
        $this->onQueue('workforce');
    }

    public function handle(RunTurns $turns, RunCarrier $carrier): void
    {
        $mine = $turns->claim();

        if ($mine === null) {
            return;
        }

        try {
            $carrier->carry($mine['run'], $mine['lease']);
        } catch (LeaseIsGone) {
            // Somebody else took it up. What was made here is not taken.
        } catch (Throwable $broken) {
            report($broken);
            $carrier->wentWrong($mine['run'], $mine['lease']);
        }

        // A place is free again. Whoever waits for it is not left until the next minute.
        $turns->waiting() > 0 && self::dispatch();
    }

    /** A worker that was killed can say nothing. Its lease runs out, and the look of the minute calls the next. */
    public function failed(?Throwable $why): void
    {
        Log::warning('workforce.run.worker_lost', ['why' => $why === null ? null : $why::class]);
    }
}
