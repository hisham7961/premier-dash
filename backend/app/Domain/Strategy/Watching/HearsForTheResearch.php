<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Models\LegalEntity;

/** A new version of the profile may make somebody a competitor who was none, and the other way round. Two parties that became one are followed as one. */
final readonly class HearsForTheResearch implements HearsOfAChange
{
    /**
     * @param  \Closure(int): void  $matchAgain  puts the matching of one company into the queue
     * @param  \Closure(int, int): void  $follow  the same for a party of it that was joined with another
     */
    public function __construct(private \Closure $matchAgain, private \Closure $follow) {}

    public function changed(LegalEntity $company, Change $change): void
    {
        if ($change->kind === Change::PROFILE) {
            ($this->matchAgain)((int) $company->id);
        }

        if ($change->kind === Change::PARTY && $change->recordId !== null) {
            ($this->follow)((int) $company->id, $change->recordId);
        }
    }
}
