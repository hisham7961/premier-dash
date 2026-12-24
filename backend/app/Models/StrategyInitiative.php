<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Work a plan asks for, with its days, what it costs, what it waits for and its milestones. */
class StrategyInitiative extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'objective_keys' => 'array', 'starts_on' => 'immutable_date', 'due_on' => 'immutable_date', 'budget_amount' => 'decimal:6', 'means' => 'array',
            'milestones' => 'array', 'waits_for' => 'array', 'project' => 'array', 'figures' => 'array', 'position' => 'integer',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(StrategyPlanVersion::class, 'strategy_plan_version_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id')->withTrashed();
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }
}
