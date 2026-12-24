<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody thought of a recommendation of the board. Taken back, it counts no more. */
class StrategyRecommendationMark extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_recommendation_marks';

    public const MARKS = ['wrong', 'irrelevant', 'useful', 'incomplete'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['taken_back_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyBoardSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(StrategyBoardSession::class, 'session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_id')->withTrashed();
    }
}
