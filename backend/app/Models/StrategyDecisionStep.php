<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of a decision: what happened, by whom, and why. */
class StrategyDecisionStep extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_decision_steps';

    protected $attributes = ['with' => '{}'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['with' => 'array', 'version' => 'integer'];
    }

    /** @return BelongsTo<StrategyDecision, $this> */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(StrategyDecision::class, 'decision_id');
    }

    /** @return BelongsTo<User, $this> */
    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_id')->withTrashed();
    }
}
