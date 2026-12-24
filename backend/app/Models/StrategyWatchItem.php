<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One thing that is followed: what it is now and was before, when it was last seen, and when it is looked at again. */
class StrategyWatchItem extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const KINDS = ['competitor', 'product', 'price', 'brand', 'site', 'channel', 'category', 'market', 'supplier', 'partner', 'opportunity', 'word', 'law'];

    // How it is followed: a page that is read again, words that are searched again, or the law on record in the compliance center.
    public const PAGE = 'page';

    public const SEARCH = 'search';

    public const LAW = 'law';

    public const SEED = 'seed';

    public const SUGGESTION = 'suggestion';

    public const SUGGESTED = 'suggested';

    public const WATCHED = 'watched';

    public const SNOOZED = 'snoozed';

    public const PAUSED = 'paused';

    public const STOPPED = 'stopped';

    public const STATES = [self::SUGGESTED, self::WATCHED, self::SNOOZED, self::PAUSED, self::STOPPED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['because' => 'array', 'now' => 'array', 'before' => 'array', 'cost' => 'array', 'snoozed_until' => 'immutable_date', 'next_at' => 'immutable_datetime', 'asked_at' => 'immutable_datetime', 'seen_at' => 'immutable_datetime', 'changed_at' => 'immutable_datetime'];
    }

    public function seenChanges(): HasMany
    {
        return $this->hasMany(StrategyWatchChange::class);
    }

    public function searches(): HasMany
    {
        return $this->hasMany(StrategySearch::class);
    }

    public function watchlist(): BelongsTo
    {
        return $this->belongsTo(StrategyWatchlist::class, 'strategy_watchlist_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function find(): BelongsTo
    {
        return $this->belongsTo(StrategyFind::class, 'strategy_find_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
