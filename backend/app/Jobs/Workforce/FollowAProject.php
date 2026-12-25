<?php

declare(strict_types=1);

namespace App\Jobs\Workforce;

use App\Domain\Workforce\Plans\FollowsUp;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Carries a project on after a piece of its work moved. Twice does no harm; one that is lost is made good by the look of the minute. */
final class FollowAProject implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(public int $project)
    {
        $this->onQueue('workforce');
    }

    public function uniqueId(): string
    {
        return (string) $this->project;
    }

    public function handle(FollowsUp $projects): void
    {
        $projects->follow($this->project);
    }
}
