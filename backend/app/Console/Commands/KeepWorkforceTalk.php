<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Talk\TalkUpkeep;
use App\Models\WorkforceOffice;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/** Ends the meetings nobody does anything in and takes away words whose time is over. An office that is off is left as it is. */
final class KeepWorkforceTalk extends Command
{
    protected $signature = 'premier:workforce-talk';

    protected $description = 'End the meetings that went quiet and forget what was said long ago';

    public function handle(OfficeContext $offices, WorkforceSwitch $switch, TalkUpkeep $upkeep): int
    {
        [$quiet, $forgotten] = [0, 0];
        /** @var Collection<int, WorkforceOffice> $all */
        $all = $offices->upkeep(static fn (): Collection => WorkforceOffice::query()->with('members')->orderBy('id')->get());

        foreach ($all->filter($switch->isOnFor(...)) as $office) {
            // What is wrong in one office keeps no other from its turn.
            try {
                $done = $offices->upkeep(static fn (): array => $upkeep->of($office), $office);
                [$quiet, $forgotten] = [$quiet + $done['quiet'], $forgotten + $done['forgotten']];
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($quiet.' meetings went quiet and the words of '.$forgotten.' entries are gone.');

        return self::SUCCESS;
    }
}
