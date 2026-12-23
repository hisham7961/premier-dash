<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * A record of a group of companies, which says itself what a reader has to hold to be shown it.
 */
interface ReadByHolders
{
    /**
     * Leave only what a reader holding these companies may be shown.
     *
     * @param  non-empty-list<int>  $held
     */
    public function whereHeld(Builder $records, array $held): void;
}
