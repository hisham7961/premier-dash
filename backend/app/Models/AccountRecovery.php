<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to let a person back in who lost their second factor and the codes they wrote down.
 *
 * It is moved by `Domain\Access\Recovery` and by nothing else. The digests, the new second factor and
 * what a person wrote are left out of every array of it: whoever shows one of them asks for it by name.
 */
class AccountRecovery extends Model
{
    /** For somebody else to agree. */
    public const WAITING = 'waiting';

    /** A link can be made, and none stands. */
    public const READY = 'ready';

    public const ISSUED = 'issued';

    /** The link was used, and the new second factor is being set up. */
    public const BEGUN = 'begun';

    public const FINISHED = 'finished';

    public const WITHDRAWN = 'withdrawn';

    /** Stopped by the person whose account it is. */
    public const CONTESTED = 'contested';

    /** The second person said no. */
    public const REFUSED = 'refused';

    public const EXPIRED = 'expired';

    /** While in one of these, nobody signs in to the account. */
    public const OPEN = [self::WAITING, self::READY, self::ISSUED, self::BEGUN];

    public const OVER = [self::FINISHED, self::WITHDRAWN, self::CONTESTED, self::REFUSED, self::EXPIRED];

    /** They type the password they have. */
    public const CONFIRM = 'confirm';

    /** They choose a new one. */
    public const SET = 'set';

    protected $guarded = ['id'];

    protected $hidden = ['link_hash', 'spoken_hash', 'session_hash', 'new_secret', 'new_password', 'identity_checked', 'reason'];

    protected function casts(): array
    {
        return [
            'identity_checked' => 'encrypted',
            'reason' => 'encrypted',
            'new_secret' => 'encrypted',
            'second_person_because' => 'array',
            'usable_from' => 'immutable_datetime',
            'stands_until' => 'immutable_datetime',
            'link_expires_at' => 'immutable_datetime',
            'begun_at' => 'immutable_datetime',
            'session_expires_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'links_made' => 'integer',
            'wrong_attempts' => 'integer',
        ];
    }

    /** Whose account it is. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /**
     * Where it stands for whoever looks now.
     *
     * A link that ran out leaves it where another can be made, and one whose own time is up is over
     * even before the clock that ends them has come round.
     */
    public function stateNow(): string
    {
        return match (true) {
            ! $this->isOpen() => (string) $this->state,
            $this->stands_until->isPast() => self::EXPIRED,
            $this->state === self::ISSUED && $this->link_expires_at->isPast(),
            $this->state === self::BEGUN && $this->session_expires_at->isPast() => self::READY,
            default => (string) $this->state,
        };
    }
}
