<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ai\Chat\ConversationsKept;
use Illuminate\Console\Command;

/** Takes away the conversations with the assistant that are past the period somebody set. Without one, none. */
class PruneConversations extends Command
{
    protected $signature = 'premier:prune-conversations {--dry-run}';

    protected $description = 'Delete conversations with the assistant whose last word is older than the period that was set';

    public function handle(ConversationsKept $kept): int
    {
        $days = $kept->days();

        if ($days === null) {
            $this->info('Conversations are kept without an end; nothing deleted.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $told = $kept->outlook($days);
            $this->info("[dry-run] {$told['would_go']} conversation(s) past {$days} days, {$told['still_needed']} more still needed.");

            return self::SUCCESS;
        }

        ['gone' => $gone, 'could_not' => $failed, 'left' => $left] = $kept->takeAway();
        $this->info("{$gone} conversation(s) deleted past {$days} days, {$failed} could not be, {$left} left for the next night.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
