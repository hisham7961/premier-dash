<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legal\Monitoring\UncomparedTexts;
use App\Jobs\FollowUncomparedText;
use Illuminate\Console\Command;

/** Chooses the texts behind rules in force that nobody has compared with the original. A job looks at each. */
final class FollowUncomparedTexts extends Command
{
    protected $signature = 'premier:follow-uncompared-texts
        {--dry-run : Say how many texts there are without queueing anything}';

    protected $description = 'Open the work of comparing each text that a rule in force rests on and nobody has compared with the original';

    public function handle(): int
    {
        $texts = UncomparedTexts::toFollow();

        if (! $this->option('dry-run')) {
            foreach ($texts as $text) {
                FollowUncomparedText::dispatch($text);
            }
        }

        $this->info(sprintf('%d text%s %s.', count($texts), count($texts) === 1 ? '' : 's', $this->option('dry-run') ? 'would be looked at' : 'queued'));

        return self::SUCCESS;
    }
}
