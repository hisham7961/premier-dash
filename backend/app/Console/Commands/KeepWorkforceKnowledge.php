<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Knowledge\KnowledgeUpkeep;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\WorkforceOffice;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

/** Writes down what is over in each office and takes away the words whose time is over. An office that is off is left as it is. */
final class KeepWorkforceKnowledge extends Command
{
    protected $signature = 'premier:workforce-knowledge';

    protected $description = 'End what an office remembers on its last day, and forget what it agreed to forget';

    public function handle(OfficeContext $offices, WorkforceSwitch $switch, KnowledgeUpkeep $upkeep): int
    {
        [$ended, $forgotten] = [0, 0];
        /** @var Collection<int, WorkforceOffice> $all */
        $all = $offices->upkeep(static fn (): Collection => WorkforceOffice::query()->with('members')->orderBy('id')->get());

        foreach ($all->filter($switch->isOnFor(...)) as $office) {
            // What is wrong in one office keeps no other from its turn.
            try {
                $done = $upkeep->of($office);
                [$ended, $forgotten] = [$ended + $done['ended'], $forgotten + $done['forgotten']];
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($ended.' items ended and '.$forgotten.' were forgotten.');

        return self::SUCCESS;
    }
}
