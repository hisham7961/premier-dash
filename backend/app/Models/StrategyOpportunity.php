<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a company could do next, from the first sign of it to what came of it. */
class StrategyOpportunity extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DISCOVER = 'discover';

    public const QUALIFY = 'qualify';

    public const RESEARCH = 'research';

    public const EVALUATE = 'evaluate';

    public const SIMULATE = 'simulate';

    public const PLAN = 'plan';

    public const AWAITING = 'awaiting_approval';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const DEFERRED = 'deferred';

    public const IN_PROGRESS = 'in_progress';

    public const COMPLETED = 'completed';

    public const ABANDONED = 'abandoned';

    public const OUTCOME_REVIEW = 'outcome_review';

    public const LEARNED = 'learned';

    /** In the order an opportunity goes through them. */
    public const STAGES = [
        self::DISCOVER, self::QUALIFY, self::RESEARCH, self::EVALUATE, self::SIMULATE, self::PLAN, self::AWAITING, self::APPROVED, self::REJECTED, self::DEFERRED,
        self::IN_PROGRESS, self::COMPLETED, self::ABANDONED, self::OUTCOME_REVIEW, self::LEARNED,
    ];

    /** Somebody thinks about it and nothing is decided. */
    public const IN_PREPARATION = [self::DISCOVER, self::QUALIFY, self::RESEARCH, self::EVALUATE, self::SIMULATE, self::PLAN];

    /** Somebody decided, or it is over. Only something new that weighs enough opens it again by itself. */
    public const SETTLED = [self::REJECTED, self::DEFERRED, self::COMPLETED, self::ABANDONED, self::LEARNED];

    public const OPEN = [...self::IN_PREPARATION, self::AWAITING, self::APPROVED, self::IN_PROGRESS, self::OUTCOME_REVIEW];

    protected $attributes = [
        'offer_keys' => '[]', 'why_us' => '[]', 'says' => '{}', 'inputs' => '{}', 'blockers' => '[]', 'newest_signs' => '{}', 'stage' => self::DISCOVER, 'round' => 1, 'seen_times' => 1, 'reopened_times' => 0, 'revision' => 1,
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'titled' => 'array', 'offer_keys' => 'array', 'why_us' => 'array', 'says' => 'array', 'inputs' => 'array', 'blockers' => 'array', 'confidence' => 'array',
            'next_step_on' => 'immutable_date', 'next_review_on' => 'immutable_date', 'deferred_until' => 'immutable_date', 'found_on' => 'immutable_date', 'last_seen_on' => 'immutable_date',
            'newest_signs' => 'array', 'started_on' => 'immutable_date', 'closed_at' => 'immutable_datetime', 'worked_at' => 'immutable_datetime', 'party_joined_at' => 'immutable_datetime',
        ];
    }

    /**
     * The same idea about the same party a second time, from before two parties became one: neither was joined to the
     * other, because one of them is agreed, waits for an answer or is closed, and one at least is open.
     *
     * @return Builder<self>
     */
    public function twins(): Builder
    {
        $all = self::query()->where('legal_entity_id', $this->legal_entity_id)->whereKeyNot($this->id);

        return $this->party_id === null || $this->party_joined_at === null || $this->joined_to_id !== null || ! str_starts_with((string) $this->subject, 'party:') ? $all->whereRaw('1 = 0')
            : $all->where('party_id', $this->party_id)->where('idea', $this->idea)->where('subject', 'like', 'party:%')->whereNull('joined_to_id')->when(! in_array($this->stage, self::OPEN, true), static fn (Builder $one): Builder => $one->whereIn('stage', self::OPEN));
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return HasMany<StrategyOpportunitySign, $this> */
    public function signs(): HasMany
    {
        return $this->hasMany(StrategyOpportunitySign::class, 'opportunity_id');
    }

    /** @return HasMany<StrategyOpportunityMove, $this> */
    public function moves(): HasMany
    {
        return $this->hasMany(StrategyOpportunityMove::class, 'opportunity_id');
    }

    /** @return HasMany<StrategyPaper, $this> */
    public function papers(): HasMany
    {
        return $this->hasMany(StrategyPaper::class, 'opportunity_id');
    }

    /** @return HasMany<StrategyOpportunityReading, $this> */
    public function readings(): HasMany
    {
        return $this->hasMany(StrategyOpportunityReading::class, 'opportunity_id');
    }

    /** @return HasMany<StrategyOpportunityReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(StrategyOpportunityReview::class, 'opportunity_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    /** @return BelongsTo<StrategyParty, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'party_id');
    }
}
