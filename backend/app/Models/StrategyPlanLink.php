<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An opportunity, a finding, a decision or any other record of the center that hangs on a part of a plan. */
class StrategyPlanLink extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const THEME = 'theme';

    public const OBJECTIVE = 'objective';

    public const INITIATIVE = 'initiative';

    public const SERVES = 'serves';

    public const THREATENS = 'threatens';

    public const LED_TO = 'led_to';

    public const ITEMS = [self::THEME, self::OBJECTIVE, self::INITIATIVE];

    public const ROLES = [self::SERVES, self::THREATENS, self::LED_TO];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ended_at' => 'immutable_datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategyPlan::class, 'strategy_plan_id');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by')->withTrashed();
    }
}
