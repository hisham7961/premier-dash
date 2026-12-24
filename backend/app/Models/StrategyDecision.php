<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One question a company has to answer, from the day it was asked to what came of the answer. */
class StrategyDecision extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_decisions';

    protected $attributes = ['state' => self::OPEN, 'severity' => 'medium', 'look_again' => '[]'];

    public const OPEN = 'open';

    public const DRAFT = 'draft';

    public const UNDER_REVIEW = 'under_review';

    public const AWAITING_APPROVAL = 'awaiting_approval';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const DEFERRED = 'deferred';

    public const IN_PROGRESS = 'in_progress';

    public const CLOSED = 'closed';

    public const REOPENED = 'reopened';

    public const OUTCOME_MEASURED = 'outcome_measured';

    public const STATES = [self::OPEN, self::DRAFT, self::UNDER_REVIEW, self::AWAITING_APPROVAL, self::APPROVED, self::REJECTED, self::DEFERRED, self::IN_PROGRESS, self::CLOSED, self::REOPENED, self::OUTCOME_MEASURED];

    /** Nobody has to do anything about it any more. */
    public const OVER = [self::REJECTED, self::CLOSED, self::OUTCOME_MEASURED];

    public const KINDS = ['market_entry', 'pricing', 'investment', 'new_offer', 'market_shift', 'discontinue', 'supplier_change', 'other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ai_conversation_id' => 'integer', 'conversation_gone_at' => 'immutable_datetime', 'asked' => 'array', 'origin' => 'array', 'look_again' => 'array', 'waits' => 'array', 'decide_by' => 'immutable_date', 'deferred_until' => 'immutable_date', 'began_on' => 'immutable_date', 'closed_on' => 'immutable_date', 'looked_again_at' => 'immutable_datetime'];
    }

    /** @return HasMany<StrategyDecisionVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(StrategyDecisionVersion::class, 'decision_id');
    }

    /** @return HasMany<StrategyBoardSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(StrategyBoardSession::class, 'decision_id');
    }

    /** @return HasMany<StrategyDecisionStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(StrategyDecisionStep::class, 'decision_id');
    }

    /** @return HasMany<StrategyOutcome, $this> */
    public function outcomes(): HasMany
    {
        return $this->hasMany(StrategyOutcome::class, 'decision_id');
    }

    /** @return HasMany<StrategyLesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(StrategyLesson::class, 'decision_id');
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }
}
