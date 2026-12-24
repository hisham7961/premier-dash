<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One meeting of the board about one version of a decision, with the packet of evidence it was given. */
class StrategyBoardSession extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_board_sessions';

    protected $attributes = ['state' => self::ASKED, 'packet' => '[]', 'versions' => '{}', 'missing' => '[]', 'attempts' => 0];

    public const ASKED = 'asked';

    public const SITTING = 'sitting';

    public const HEARD = 'heard';

    public const FAILED = 'failed';

    /** Why it was called. */
    public const BECAUSE = ['person', 'opportunity', 'alert'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['packet' => 'array', 'versions' => 'array', 'missing' => 'array', 'attempts' => 'integer', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<StrategyDecision, $this> */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(StrategyDecision::class, 'decision_id');
    }

    /** @return BelongsTo<StrategyDecisionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(StrategyDecisionVersion::class, 'decision_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function calledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'called_by')->withTrashed();
    }

    /** @return HasMany<StrategyBoardVoice, $this> */
    public function voices(): HasMany
    {
        return $this->hasMany(StrategyBoardVoice::class, 'session_id');
    }

    /** @return HasOne<StrategyBoardResult, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(StrategyBoardResult::class, 'session_id');
    }

    /** @return HasMany<StrategyBoardWords, $this> */
    public function words(): HasMany
    {
        return $this->hasMany(StrategyBoardWords::class, 'session_id');
    }

    /** @return HasMany<StrategyRecommendationMark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(StrategyRecommendationMark::class, 'session_id');
    }
}
