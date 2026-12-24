<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One walk through what the public bodies of a place publish, on one subject or on none in particular. */
class LegalDiscovery extends Model
{
    public const WAITING = 'waiting';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const STOPPED = 'stopped';

    public const STATES = [self::WAITING, self::RUNNING, self::DONE, self::STOPPED];

    public const UNDER_WAY = [self::WAITING, self::RUNNING];

    public const BY_SCHEDULE = 'schedule';

    public const BY_A_PERSON = 'person';

    /** Which company is on a row of that company, and not here. */
    public const FOR_A_COMPANY = 'company';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sites' => 'array',
            'asked_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    public function finds(): HasMany
    {
        return $this->hasMany(LegalDiscoveryFind::class)->orderBy('id');
    }

    public function isUnderWay(): bool
    {
        return in_array($this->state, self::UNDER_WAY, true);
    }
}
