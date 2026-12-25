<?php

declare(strict_types=1);

namespace App\Jobs\Workforce;

use App\Domain\Workforce\Academy\TrialDesk;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Carries out a trial somebody asked for. One that broke is not tried again by itself: it says so and is asked for anew. */
final class TryAnEmployee implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $trial)
    {
        $this->onQueue('workforce');
        $this->afterCommit();
    }

    public function handle(TrialDesk $trials): void
    {
        $trials->carry($this->trial);
    }

    public function failed(?Throwable $why): void
    {
        app(TrialDesk::class)->gaveUp($this->trial, 'the_worker_stopped');
    }
}
