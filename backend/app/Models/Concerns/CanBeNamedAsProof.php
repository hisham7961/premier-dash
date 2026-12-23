<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Access\CompanyContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * A paper or a letter that somebody names by its number to show something else with.
 *
 * Nobody shows something with what they could not open themselves. One they could not open reads as one that
 * is not there, so that trying one number after another tells nobody what there is. Whoever filed it knows
 * what it is, whichever companies it was then filed under.
 */
trait CanBeNamedAsProof
{
    /**
     * @param  list<int|string|null>  $namedBefore  what the record names already. Whoever changes the rest of
     *                                              it need not take away what somebody else showed it with.
     */
    public function scopeOpenToWhoeverAsks(Builder $query, array $namedBefore = []): Builder
    {
        $context = app(CompanyContext::class);
        $who = $context->user();

        // Work done for nobody in particular carries on what a person named.
        return $who === null ? $query : $query->where(static fn (Builder $either): Builder => $either
            ->where(static fn (Builder $reached): Builder => $reached->stillReachedWith($context->grantedIds()))
            ->orWhere($query->qualifyColumn('recorded_by'), $who->id)
            ->orWhereIn($query->qualifyColumn('id'), array_values(array_filter($namedBefore))));
    }
}
