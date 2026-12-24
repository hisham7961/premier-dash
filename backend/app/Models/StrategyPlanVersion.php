<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a plan said on a day. A draft is written on; from the day it was handed in it stays as it is. */
class StrategyPlanVersion extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DRAFT = 'draft';

    public const WAITING = 'waiting';

    public const IN_FORCE = 'in_force';

    public const REPLACED = 'replaced';

    public const REFUSED = 'refused';

    public const LEFT = 'left';

    public const STATES = [self::DRAFT, self::WAITING, self::IN_FORCE, self::REPLACED, self::REFUSED, self::LEFT];

    public const BY_A_PERSON = 'person';

    public const FROM_A_QUESTION = 'question';

    public const FROM_A_REVIEW = 'review';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'revision' => 'integer', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date',
            'countries' => 'array', 'segment_keys' => 'array', 'offer_keys' => 'array', 'themes' => 'array', 'assumptions' => 'array', 'risks' => 'array',
            'steps' => 'array', 'reasons' => 'array', 'analyses' => 'array', 'law_marks' => 'array', 'writers' => 'array',
            'submitted_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategyPlan::class, 'strategy_plan_id');
    }

    public function writtenOn(): BelongsTo
    {
        return $this->belongsTo(StrategyPlanVersion::class, 'written_on_id');
    }

    public function objectives(): HasMany
    {
        return $this->hasMany(StrategyObjective::class);
    }

    public function keyResults(): HasMany
    {
        return $this->hasMany(StrategyKeyResult::class);
    }

    public function initiatives(): HasMany
    {
        return $this->hasMany(StrategyInitiative::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
