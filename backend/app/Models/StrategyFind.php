<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something the center found and thinks may matter to this company, with what speaks for it and against it. */
class StrategyFind extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const STRONG = 'strong';

    /** It may be something, and too little speaks for it. It is never more than that by itself. */
    public const WEAK = 'weak';

    /** It was looked at and does not fit. It stays readable with the reason. */
    public const SET_ASIDE = 'set_aside';

    public const STRENGTHS = [self::STRONG, self::WEAK, self::SET_ASIDE];

    public const SUGGESTED = 'suggested';

    public const CONFIRMED = 'confirmed';

    public const EXCLUDED = 'excluded';

    public const REJECTED = 'rejected';

    public const STATES = [self::SUGGESTED, self::CONFIRMED, self::EXCLUDED, self::REJECTED];

    /** The same offer to the same people, others for the same need, and the same offer somewhere else. */
    public const CLOSENESS = ['direct', 'indirect', 'aspirational', 'unknown'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['why' => 'array', 'against' => 'array', 'confidence' => 'array', 'matched' => 'array', 'claims' => 'array', 'versions' => 'array', 'places' => 'array', 'is_exploratory' => 'boolean', 'decided_at' => 'immutable_datetime', 'found_on' => 'immutable_date', 'seen_on' => 'immutable_date'];
    }

    /**
     * Somebody outside stands in the one book of parties, and another part of the center may have decided about
     * them there. A row that was merged counts as decided the way the one it became is.
     */
    public function decision(): string
    {
        $party = $this->party;

        return match (true) {
            $party === null => $this->state,
            $party->state === StrategyParty::MERGED => $party->mergedInto?->state === null || $party->mergedInto->state === StrategyParty::MERGED ? self::CONFIRMED : $party->mergedInto->state,
            default => $party->state,
        };
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDecided(Builder $query, string $state): Builder
    {
        return $query->where(static fn (Builder $any): Builder => $any
            ->where(static fn (Builder $own): Builder => $own->whereNull('strategy_party_id')->where('state', $state))
            ->orWhereHas('party', static fn (Builder $party): Builder => $party->where('state', $state)
                ->orWhere(static fn (Builder $merged): Builder => $merged->where('state', StrategyParty::MERGED)->whereHas('mergedInto', static fn (Builder $into): Builder => $into->where('state', $state)))));
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function score(): BelongsTo
    {
        return $this->belongsTo(StrategyScore::class, 'strategy_score_id');
    }

    public function firstRun(): BelongsTo
    {
        return $this->belongsTo(StrategyResearchRun::class, 'first_run_id');
    }

    public function lastRun(): BelongsTo
    {
        return $this->belongsTo(StrategyResearchRun::class, 'last_run_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
