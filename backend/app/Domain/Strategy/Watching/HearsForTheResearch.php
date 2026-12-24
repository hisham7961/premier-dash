<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Models\LegalEntity;

/** A new version of the profile may make somebody a competitor who was none, and the other way round. */
final readonly class HearsForTheResearch implements HearsOfAChange
{
    /** @param  \Closure(int): void  $matchAgain  puts the matching of one company into the queue */
    public function __construct(private \Closure $matchAgain) {}

    public function changed(LegalEntity $company, Change $change): void
    {
        if ($change->kind === Change::PROFILE) {
            ($this->matchAgain)((int) $company->id);
        }
    }
}
