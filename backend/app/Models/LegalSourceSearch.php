<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One time the web was searched for where the law of a place on a subject is published, by somebody or by
 * the legal officer at the cost of whoever stands in `asked_by`.
 *
 * The law belongs to nobody, so the row names no company and everybody who may read the law may read it.
 */
class LegalSourceSearch extends Model
{
    public const WAITING = 'waiting';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const STOPPED = 'stopped';

    /** Asked for and not at its end. */
    public const UNDER_WAY = [self::WAITING, self::RUNNING];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'left_out' => 'array',
            'begun_by_officer' => 'boolean',
            'asked_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return HasMany<LegalSourceFind, $this> */
    public function finds(): HasMany
    {
        return $this->hasMany(LegalSourceFind::class)->orderBy('id');
    }

    public function isUnderWay(): bool
    {
        return in_array($this->state, self::UNDER_WAY, true);
    }
}
