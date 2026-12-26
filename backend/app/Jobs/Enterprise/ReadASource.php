<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Connect\Runs\Runner;
use App\Models\ConnectRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One slice of one reading. Then it goes back to the end of the line, so that ten years of one company do not stand
 * before the morning of another. Whether it may run, whose turn it is and whether another worker has it is asked when
 * it is taken; one too many finds nothing to do.
 */
final class ReadASource implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public const QUEUE = 'connect';

    /** It is taken up by its own lease and never by the queue: a question that was asked is not asked twice behind its back. */
    public int $tries = 1;

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $company, public readonly int $run)
    {
        $this->onQueue(self::QUEUE);
        $this->afterCommit();
    }

    /** Its next slice, after so many seconds. */
    public static function next(ConnectRun $run, int $seconds = 0): void
    {
        if ($run->state === ConnectRun::QUEUED) {
            self::dispatch((int) $run->legal_entity_id, (int) $run->id)->delay($seconds > 0 ? $seconds : null);
        }
    }

    public function handle(Runner $runner): void
    {
        $this->after($runner->take($this->company, $this->run));
    }

    public function failed(?Throwable $why): void
    {
        $this->after(app(Runner::class)->brokeOff($this->company, $this->run));
    }

    private function after(?int $seconds): void
    {
        if ($seconds !== null) {
            self::dispatch($this->company, $this->run)->delay($seconds > 0 ? $seconds : null);
        }
    }
}
