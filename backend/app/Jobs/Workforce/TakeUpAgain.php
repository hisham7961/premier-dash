<?php

declare(strict_types=1);

namespace App\Jobs\Workforce;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Work\RunTurns;
use App\Models\WorkforceOffice;
use App\Models\WorkforceRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * An office, or something in it, goes on after a pause: its work begins now and not at the next look of the clock.
 * Were this lost, `premier:workforce-orders` does the same within five minutes.
 */
final class TakeUpAgain implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly ?int $office)
    {
        $this->onQueue('workforce');
        $this->afterCommit();
    }

    public function uniqueFor(): int
    {
        return max(60, $this->timeout);
    }

    public function uniqueId(): string
    {
        return (string) ($this->office ?? 'all');
    }

    public function handle(OfficeContext $offices, WorkforceSwitch $switch, OrderBoard $board, RunTurns $turns): void
    {
        foreach ($offices->upkeep(fn (): array => WorkforceOffice::query()->when($this->office !== null, fn ($all) => $all->whereKey($this->office))->orderBy('id')->get()->all()) as $office) {
            if ($offices->upkeep(static fn (): bool => $switch->worksFor($office), $office)) {
                $board->tidy($office);
                // Only what was laid by for a rest. What waits after a fault keeps its pause.
                $offices->upkeep(static fn () => WorkforceRun::query()->where('office_id', $office->id)->where('state', WorkforceRun::QUEUED)->where('not_before', '>', now()->utc())->whereIn('why', ['held', OrderStanding::OFFICE_RESTS])->update(['not_before' => null]), $office);
            }
        }

        // What is with nobody is for the look of the clock: it knows how long a worker may be silent.
        $turns->call();
    }
}
