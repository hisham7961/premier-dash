<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Research\LettingGo;
use Illuminate\Console\Command;

/** Lets go of the words of public pages that were kept as long as they may be. Facts and marks stay. */
class ResearchUpkeep extends Command
{
    protected $signature = 'premier:research-upkeep';

    protected $description = 'Let go of the words of public pages after their time, and of old visits';

    public function handle(LettingGo $upkeep): int
    {
        $gone = $upkeep->run();
        $this->info(sprintf('%d page(s) without their words from now on, %d old visit(s) deleted.', $gone['wordings'], $gone['visits']));

        return self::SUCCESS;
    }
}
