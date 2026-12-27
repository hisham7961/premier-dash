<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One thing a company could do better, for one cause, whoever saw it. What it is worth stands in its values and what happened in its steps; its stage follows from what was done and is never set by hand. */
class EnterpriseImprovement extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DISCOVERED = 'discovered';

    public const INVESTIGATED = 'investigated';

    public const MEASURED = 'measured';

    public const SIMULATED = 'simulated';

    public const RECOMMENDED = 'recommended';

    public const APPROVED = 'approved';

    public const ASSIGNED = 'assigned';

    public const CARRIED_OUT = 'carried_out';

    public const VERIFIED = 'verified';

    public const LEARNED = 'learned';

    public const DROPPED = 'dropped';

    /** In the order they follow one another. */
    public const STAGES = [self::DISCOVERED, self::INVESTIGATED, self::MEASURED, self::SIMULATED, self::RECOMMENDED, self::APPROVED, self::ASSIGNED, self::CARRIED_OUT, self::VERIFIED, self::LEARNED, self::DROPPED];

    public const SAVING = 'saving';

    public const REVENUE = 'revenue';

    /** Money that was missing. What is won of it is what came in. */
    public const LEAK = 'leak';

    public const KINDS = [self::SAVING, self::REVENUE, self::LEAK];

    public const OUTCOMES = ['won', 'nothing', 'lost'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'areas' => 'array', 'titled' => 'array', 'options' => 'array', 'recommended' => 'integer', 'measure' => 'array', 'lock_version' => 'integer', 'from_day' => 'immutable_date', 'until_day' => 'immutable_date',
            'done_on' => 'immutable_date', 'look_on' => 'immutable_date', 'approved_at' => 'immutable_datetime', 'lesson_read_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    /** One that is over: nothing of it changes any more, but what is found out about its amount. */
    public function isOver(): bool
    {
        return $this->ended_at !== null;
    }

    /** Whether it has come at least as far as this stage. One that was dropped came as far as nothing. */
    public function isPast(string $stage): bool
    {
        return $this->stage !== self::DROPPED && array_search($this->stage, self::STAGES, true) >= array_search($stage, self::STAGES, true);
    }

    /** Somebody was asked for a yes and has not answered. */
    public function isAsked(): bool
    {
        return $this->stage === self::RECOMMENDED && $this->asked_by !== null;
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return HasMany<EnterpriseValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(EnterpriseValue::class)->orderBy('id');
    }

    /** @return HasMany<EnterpriseImprovementLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(EnterpriseImprovementLink::class)->orderBy('id');
    }

    /** @return HasMany<EnterpriseImprovementStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(EnterpriseImprovementStep::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function lessonAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lesson_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function lessonReader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lesson_read_by')->withTrashed();
    }

    /** @return BelongsTo<EnterpriseImprovement, $this> the one it was made a part of */
    public function joinedTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'joined_to_id');
    }
}
