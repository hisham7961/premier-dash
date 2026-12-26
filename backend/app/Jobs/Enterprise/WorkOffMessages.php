<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Connect\Hooks\MessageWork;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Works off what came in at the doors of one company, a slice at a time, so that a flood at one leaves the others their turn. */
final class WorkOffMessages implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use OneSliceOfACompany;
    use Queueable;

    public function __construct(public readonly int $company)
    {
        $this->inTheLine();
    }

    public function handle(MessageWork $work): void
    {
        $this->carry($work->slice(...));
    }
}
