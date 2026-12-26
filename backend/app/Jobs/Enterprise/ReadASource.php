<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Runs\Runner;
use App\Models\ConnectRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Str;
use Throwable;

/**
 * One slice of one reading. Then it goes back to the end of the line, so that ten years of one company do not stand
 * before the morning of another. Whether it may run, whose turn it is and whether another worker has it is asked when
 * it is taken.
 *
 * A reading has one turn at a time, and the job carries its number: of several that were sent for one, the first that comes
 * has it and the others find nothing to do. It is the lease of the slice too, so a worker that broke lets go of its own.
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

    public function __construct(public readonly int $company, public readonly int $run, public readonly string $turn)
    {
        $this->onQueue(self::QUEUE);
        $this->afterCommit();
    }

    /** Its next slice, after so many seconds. */
    public static function next(ConnectRun $run, int $seconds = 0): void
    {
        if ($run->state === ConnectRun::QUEUED) {
            $run->update(['turn' => (string) Str::uuid()]);
            self::dispatch((int) $run->legal_entity_id, (int) $run->id, (string) $run->turn)->delay($seconds > 0 ? $seconds : null);
        }
    }

    /** Nobody came for it. The turn stays the same, so one that only stood in a long line has not lost its place there. */
    public static function sendAgain(ConnectRun $run): void
    {
        $isUsedUp = $run->turn === null || $run->turn === $run->lease;
        $run->update(['turn' => $isUsedUp ? (string) Str::uuid() : $run->turn, 'updated_at' => now()]);
        self::dispatch((int) $run->legal_entity_id, (int) $run->id, (string) $run->turn);
    }

    public function handle(Runner $runner): void
    {
        $this->after($runner->take($this->company, $this->run, $this->turn));
    }

    public function failed(?Throwable $why): void
    {
        // The queue handed it out a second time while the first worker has it. Whether that one lives its lease says.
        if ($why instanceof MaxAttemptsExceededException && ! $why instanceof TimeoutExceededException) {
            return;
        }

        $this->after(app(Runner::class)->brokeOff($this->company, $this->run, $this->turn));
    }

    private function after(?int $seconds): void
    {
        if ($seconds !== null) {
            app(LegalEntityContext::class)->runOnly($this->company, fn () => self::next(ConnectRun::query()->findOrFail($this->run), $seconds));
        }
    }
}
