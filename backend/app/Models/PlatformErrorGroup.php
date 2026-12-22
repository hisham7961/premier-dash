<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One fault, however many times it happened.
 *
 * The identity is the fingerprint, not the row: two occurrences of the same broken query are one
 * group with a count, because a list of four thousand identical rows tells the owner less than one
 * row saying "this, four thousand times, since Tuesday".
 */
class PlatformErrorGroup extends Model
{
    public const OPEN = 'open';

    public const ACKNOWLEDGED = 'acknowledged';

    public const RESOLVED = 'resolved';

    public const IGNORED = 'ignored';

    public const STATES = [self::OPEN, self::ACKNOWLEDGED, self::RESOLVED, self::IGNORED];

    /** The states a reader is not asking about when they open the explorer. */
    public const QUIET_STATES = [self::RESOLVED, self::IGNORED];

    public const SURFACES = ['api', 'web', 'mobile', 'worker', 'scheduler'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurrences' => 'integer',
            'affected_users' => 'integer',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'state_changed_at' => 'immutable_datetime',
            'forwarded_at' => 'immutable_datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(PlatformErrorEvent::class);
    }

    public function stateChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'state_changed_by')->withTrashed();
    }

    /** Still wanting somebody's attention. */
    public function scopeStillOpen(Builder $query): Builder
    {
        return $query->whereNotIn('state', self::QUIET_STATES);
    }

    /**
     * Whether a resolved fault has happened again since it was resolved.
     *
     * The question the explorer has to answer that a plain state cannot: a group marked resolved on
     * Monday and last seen on Thursday is not resolved, and showing it as resolved is how a known
     * fault goes quiet in the interface while it is still breaking somebody's screen.
     */
    public function hasRegressed(): bool
    {
        return $this->state === self::RESOLVED
            && $this->state_changed_at !== null
            && $this->last_seen_at !== null
            && $this->last_seen_at->greaterThan($this->state_changed_at);
    }

    /** Whether this fault reached more than the one person who reported it. */
    public function isWidespread(): bool
    {
        return $this->affected_users > 1;
    }
}
