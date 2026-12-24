<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How an objective is told to be reached: a figure of the registry, or something a person counts. */
class StrategyKeyResult extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const METRIC = 'metric';

    public const COUNTED = 'counted';

    public const UP = 'up';

    public const DOWN = 'down';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['baseline' => 'array', 'baseline_on' => 'immutable_date', 'target' => 'decimal:6', 'target_on' => 'immutable_date', 'position' => 'integer'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(StrategyPlanVersion::class, 'strategy_plan_version_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id')->withTrashed();
    }
}
