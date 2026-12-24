<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Scopes\CountsStillScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * For a record of an outside party that may stand once only, where two parties turned out to be one and both had it.
 *
 * One of the two counts from then on. The other is never deleted and never counted: it keeps what was said in it,
 * by whom and when, and names the one it went into.
 *
 * @property int|null $joined_into_id
 */
trait GoesIntoAnother
{
    public static function bootGoesIntoAnother(): void
    {
        // Last of all: whose a row is, is asked before whether it counts.
        static::whenBooted(static fn () => static::addGlobalScope(new CountsStillScope));
    }

    /** With those that went into another. For the history of one of them, and to find what an old address meant. */
    public function scopeWithThoseThatWent(Builder $records): Builder
    {
        return $records->withoutGlobalScope(CountsStillScope::class);
    }

    /** @return HasMany<static, $this> what went into this one, with what it said */
    public function thoseThatWent(): HasMany
    {
        return $this->hasMany(static::class, 'joined_into_id')->withoutGlobalScope(CountsStillScope::class);
    }

    /** This one does not count any more and says so, and what had gone into it before goes along. */
    public function goInto(self $kept): void
    {
        static::query()->withThoseThatWent()->whateverItNeeds()->where('joined_into_id', $this->getKey())->update(['joined_into_id' => $kept->getKey()]);
        // The day it was last said on is part of what it says.
        $this->timestamps = false;
        $this->forceFill(['joined_into_id' => $kept->getKey()])->save();
    }

    /** The number of the row that counts for this one by now: its own, or that of the one it went into. */
    public static function whichCountsFor(int $id): int
    {
        return (int) (static::query()->withThoseThatWent()->whateverItNeeds()->whereKey($id)->value('joined_into_id') ?? $id);
    }
}
