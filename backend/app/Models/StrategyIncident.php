<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One thing that is wrong, or that could be won, however often and by whatever it is found. */
class StrategyIncident extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const OPEN = 'open';

    public const TAKEN = 'taken';

    public const SNOOZED = 'snoozed';

    public const MUTED = 'muted';

    public const SETTLED = 'settled';

    public const CLOSED = 'closed';

    public const STATES = [self::OPEN, self::TAKEN, self::SNOOZED, self::MUTED, self::SETTLED, self::CLOSED];

    /** Somebody still has to look at it. */
    public const LIVE = [self::OPEN, self::TAKEN];

    /** Still there, and somebody chose not to be asked about it now. */
    public const PUT_OFF = [self::SNOOZED, self::MUTED];

    public const RIGHT = 'right';

    public const FALSE_ALARM = 'false_alarm';

    public const KNOWN = 'known';

    /** It is so, and not worth anybody's time here. */
    public const NOT_WORTH_IT = 'not_worth_it';

    public const VERDICTS = [self::RIGHT, self::FALSE_ALARM, self::KNOWN, self::NOT_WORTH_IT];

    /** The same thing again is not asked again. */
    public const DISMISSED = [self::FALSE_ALARM, self::KNOWN, self::NOT_WORTH_IT];

    protected $attributes = ['judged_before' => '[]', 'events' => '[]'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['titled' => 'array', 'told' => 'array', 'confidence' => 'array', 'diagnosis' => 'array', 'impact' => 'array', 'missing' => 'array', 'objective' => 'array', 'detectors' => 'array', 'judged_before' => 'array', 'events' => 'array', 'parts' => 'array', 'as_before' => 'array', 'on_day' => 'immutable_date', 'quiet_until' => 'immutable_date', 'seen_times' => 'integer', 'reopened_times' => 'integer', 'book_id' => 'integer', 'data_as_of' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime', 'last_changed_at' => 'immutable_datetime', 'escalated_at' => 'immutable_datetime', 'told_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'verdict_at' => 'immutable_datetime'];
    }

    /**
     * Those this guardian sees. One from before the parts were kept is seen by whoever found it.
     *
     * @param  Builder<StrategyIncident>  $all
     */
    #[Scope]
    protected function seenBy(Builder $all, StrategyGuardian $guardian): void
    {
        $all->where(static fn (Builder $either) => $either->whereNotNull('parts->'.$guardian->guardian)->orWhere(static fn (Builder $older) => $older->whereNull('parts')->where('guardian_id', $guardian->id)));
    }

    /** @return BelongsTo<StrategyGuardian, $this> */
    public function watcher(): BelongsTo
    {
        return $this->belongsTo(StrategyGuardian::class, 'guardian_id');
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /** @return HasMany<StrategyFinding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(StrategyFinding::class, 'incident_id');
    }

    /** @return HasMany<StrategyIncidentStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(StrategyIncidentStep::class, 'incident_id');
    }

    /** @return HasMany<StrategyRemedy, $this> */
    public function remedies(): HasMany
    {
        return $this->hasMany(StrategyRemedy::class, 'incident_id');
    }
}
