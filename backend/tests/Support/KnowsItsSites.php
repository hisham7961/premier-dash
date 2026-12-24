<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\ResearchHost;

/**
 * Sites whose rules for readers were read a moment ago.
 *
 * Every public page is read over the one way all research has, and that way asks for the robots file of a site
 * first and leaves a pause between two requests. A test about a page says here that both are settled.
 */
trait KnowsItsSites
{
    private function hasNoRobotsFile(string ...$hosts): void
    {
        config(['premier.research.seconds_between' => 0]);

        foreach ($hosts as $host) {
            ResearchHost::query()->updateOrCreate(['host' => $host], ['robots' => ResearchHost::ROBOTS_NONE, 'robots_read_at' => now()]);
        }
    }
}
