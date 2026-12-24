<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What has changed under a plan in force since it was approved, and the draft that was made of it. */
class StrategyPlanReview extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const OPEN = 'open';

    /** Another version was approved since. */
    public const SETTLED = 'settled';

    public const SET_ASIDE = 'set_aside';

    /** A later look found something else. */
    public const REPLACED = 'replaced';

    public const STATES = [self::OPEN, self::SETTLED, self::SET_ASIDE, self::REPLACED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['on_day' => 'immutable_date', 'found' => 'array', 'decided_at' => 'immutable_datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategyPlan::class, 'strategy_plan_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(StrategyPlanVersion::class, 'strategy_plan_version_id');
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(StrategyPlanVersion::class, 'draft_version_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
