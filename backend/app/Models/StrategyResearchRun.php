<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One time the center went looking for something: what for, in which words, how far it may go and how far it came. */
class StrategyResearchRun extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const WAITING = 'waiting';

    public const RUNNING = 'running';

    /** Something is used up or held, and it goes on from where it stopped. */
    public const PAUSED = 'paused';

    public const FINISHED = 'finished';

    public const STOPPED = 'stopped';

    public const FAILED = 'failed';

    public const STATES = [self::WAITING, self::RUNNING, self::PAUSED, self::FINISHED, self::STOPPED, self::FAILED];

    /** The ones that still have something to do. */
    public const OPEN = [self::WAITING, self::RUNNING, self::PAUSED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['aim' => 'array', 'gaps' => 'array', 'limits' => 'array', 'taken' => 'array', 'is_exploratory' => 'boolean', 'asked_on' => 'immutable_date', 'again_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(StrategyResearchStep::class);
    }

    public function searches(): HasMany
    {
        return $this->hasMany(StrategySearch::class);
    }

    /** What this run saw last. A thing that a later run saw again is told there. */
    public function finds(): HasMany
    {
        return $this->hasMany(StrategyFind::class, 'last_run_id');
    }

    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    public function stoppedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by')->withTrashed();
    }

    public function profileVersion(): BelongsTo
    {
        return $this->belongsTo(StrategyProfileVersion::class, 'profile_version_id');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
