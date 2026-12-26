<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use Illuminate\Database\Query\Builder;

/** One sale is one sale, however many sources tell of it. */
interface CountsASaleOnce
{
    /**
     * Leaves out of a question over orders those that are the same sale as another order in it.
     *
     * @param  string  $order  the alias of `fabric_orders` in the question
     * @param  non-empty-list<int>  $sources  those that are counted: only what one of them tells stands in for another
     */
    public function leaveOutTheSame(Builder $query, string $order, array $sources): void;
}
