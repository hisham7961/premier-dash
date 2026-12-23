<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\Recovery\Recoveries;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * End one recovery nobody finished in its time, and let the account's holder sign in again as before.
 *
 * Asks again whether its time is up, because it may have been finished or taken back since it was
 * queued.
 */
final class ExpireAccountRecovery implements ShouldQueue
{
    use Queueable;

    /** Ending it twice ends it once, so it is tried again. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 60;

    public function __construct(public readonly int $recoveryId) {}

    public function handle(Recoveries $recoveries): void
    {
        $recoveries->lapse($this->recoveryId);
    }

    /** It stands with its time up, which opens nothing: its link says so itself. The next look asks again. */
    public function failed(?Throwable $e): void
    {
        Log::warning('access.account_recovery_not_ended', [
            'account_recovery_id' => $this->recoveryId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
