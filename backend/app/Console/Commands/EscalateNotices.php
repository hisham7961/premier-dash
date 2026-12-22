<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Notifications\NoticeEscalation;
use Illuminate\Console\Command;

/**
 * Raise again, one level up, the notices nobody answered in time.
 */
class EscalateNotices extends Command
{
    protected $signature = 'notifications:escalate';

    protected $description = 'Tell the people who can act about legal notices nobody has answered';

    public function handle(NoticeEscalation $escalation): int
    {
        $counts = $escalation->run();

        $this->line(sprintf(
            '%d unanswered, %d raised again, %d already settled.',
            $counts['unanswered'],
            $counts['escalated'],
            $counts['settled'],
        ));

        return self::SUCCESS;
    }
}
