<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Plans\FollowsUp;
use Illuminate\Console\Command;

final class FollowWorkforceProjects extends Command
{
    protected $signature = 'premier:workforce-projects';

    protected $description = 'Carry on projects of the offices whose work moved, take up what was decided elsewhere and ask what became of them on their day';

    public function handle(FollowsUp $projects): int
    {
        $this->info($projects->look().' projects looked at.');

        return self::SUCCESS;
    }
}
