<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How far an initiative or one of its milestones was on a day, in the words of whoever says so. */
class StrategyPlanStep extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const NOT_BEGUN = 'not_begun';

    public const UNDERWAY = 'underway';

    public const HELD_UP = 'held_up';

    public const DONE = 'done';

    public const DROPPED = 'dropped';

    public const STATES = [self::NOT_BEGUN, self::UNDERWAY, self::HELD_UP, self::DONE, self::DROPPED];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['on_day' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategyPlan::class, 'strategy_plan_id');
    }

    public function notedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'noted_by')->withTrashed();
    }
}
