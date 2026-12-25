<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Contracts\Recall;
use App\Domain\Workforce\Knowledge\RecallLimits;
use App\Domain\Workforce\Knowledge\ToKeep;

/** While nobody remembers, nothing is known and nothing is kept. */
final readonly class NoMemory implements Keeper, Recall
{
    public function for(ActingFor $acting, string $about, RecallLimits $limits = new RecallLimits): array
    {
        return [];
    }

    public function propose(ActingFor $by, ToKeep $what): array
    {
        return [null, ['memory_is_not_there']];
    }

    public function remember(ActingFor $by, ToKeep $what): array
    {
        return [null, ['memory_is_not_there']];
    }
}
