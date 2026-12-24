<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legal\Discovery\Discoveries;
use Illuminate\Console\Command;

/** Begins a walk for each place whose turn has come. It reads public sites only and costs nothing. */
final class LookForLaw extends Command
{
    protected $signature = 'premier:look-for-law {--dry-run : List the places without beginning anything}';

    protected $description = 'Look through what the public bodies of each place in use publish for texts of the law nobody entered';

    public function handle(Discoveries $discoveries): int
    {
        $begun = 0;

        foreach ($discoveries->due() as $place) {
            $problems = $this->option('dry-run') ? [] : $discoveries->ask($place, null, null)[1];
            $begun += (int) ($problems === []);
            $this->line(sprintf('%s: %s', $place->name, $problems === [] ? ($this->option('dry-run') ? 'its turn has come' : 'begun') : implode(', ', $problems)));
        }

        $this->info($begun === 0 ? 'Nothing is due.' : $begun.($this->option('dry-run') ? ' would be begun.' : ' begun.'));

        return self::SUCCESS;
    }
}
