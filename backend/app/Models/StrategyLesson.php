<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a company learned from one of its decisions. It serves no other company. */
class StrategyLesson extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_lessons';

    protected $attributes = ['state' => self::PROPOSED];

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const RETIRED = 'retired';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyDecision, $this> */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(StrategyDecision::class, 'decision_id');
    }

    /** @return BelongsTo<User, $this> */
    public function writtenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
