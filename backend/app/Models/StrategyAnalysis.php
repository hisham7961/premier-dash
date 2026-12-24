<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One look at how the company stands: strengths and threats, its surroundings, its offers, a map, cases, uses of money. */
class StrategyAnalysis extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const SWOT = 'swot';

    public const PESTLE = 'pestle';

    public const FORCES = 'forces';

    public const BCG = 'bcg';

    public const POSITIONING = 'positioning';

    public const SCENARIOS = 'scenarios';

    public const CAPITAL = 'capital';

    public const KINDS = [self::SWOT, self::PESTLE, self::FORCES, self::BCG, self::POSITIONING, self::SCENARIOS, self::CAPITAL];

    public const LIVE = 'live';

    public const ENDED = 'ended';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['frame' => 'array', 'looked_at' => 'immutable_datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StrategyPlan::class, 'strategy_plan_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StrategyAnalysisItem::class);
    }

    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
