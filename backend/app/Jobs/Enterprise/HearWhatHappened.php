<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Fabric\Events\Turns;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Lets those who hear have their turn with what happened in one company, a slice at a time. */
final class HearWhatHappened implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use OneSliceOfACompany;
    use Queueable;

    public function __construct(public readonly int $company)
    {
        $this->inTheLine();
    }

    public function handle(Turns $turns): void
    {
        $this->carry($turns->slice(...));
    }
}
