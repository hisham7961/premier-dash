<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\RecallLimits;

/**
 * What is known about something, for one office and one reader, asked of where it lives. Nothing of another office
 * comes back, also for an employee that works in both. Answered by `memory`; until then nothing is known.
 */
interface Recall
{
    /** @return list<Known> the nearest first */
    public function for(ActingFor $acting, string $about, RecallLimits $limits = new RecallLimits): array;
}
