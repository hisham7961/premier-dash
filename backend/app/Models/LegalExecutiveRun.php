<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One review the executives went through together for one legal entity.
 *
 * What it came to is one of three things and none of them is that the entity complies: something is
 * open, nothing open was found, or it cannot be said because something could not be found out.
 */
class LegalExecutiveRun extends Model
{
    use LegalEntityScoped;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    /** It got through, and one of them did not. */
    public const INCOMPLETE = 'incomplete';

    public const FAILED = 'failed';

    public const REFUSED = 'refused';

    /** It is over, one way or another. */
    public const OVER = [self::FINISHED, self::INCOMPLETE, self::FAILED, self::REFUSED];

    public const BY_SCHEDULE = 'schedule';

    public const ASKED = 'asked';

    public const UNKNOWN = 'unknown';

    public const ACTION_NEEDED = 'action_needed';

    public const NOTHING_FOUND = 'nothing_found';

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::QUEUED];

    protected function casts(): array
    {
        return [
            'period_from' => 'immutable_date',
            'period_to' => 'immutable_date',
            'days_ahead' => 'integer',
            'with_words' => 'boolean',
            'because' => 'array',
            'open' => 'array',
            'seen_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'conversation_gone_at' => 'immutable_datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of')->withTrashed();
    }

    public function officerRun(): BelongsTo
    {
        return $this->belongsTo(LegalOfficerRun::class, 'legal_officer_run_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    /** @return HasMany<LegalExecutiveStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(LegalExecutiveStep::class)->orderBy('position');
    }

    public function isOver(): bool
    {
        return in_array($this->state, self::OVER, true);
    }

    /** @param  Builder<LegalExecutiveRun>  $query */
    public function scopeThrough(Builder $query): Builder
    {
        return $query->whereIn('state', [self::FINISHED, self::INCOMPLETE]);
    }
}
