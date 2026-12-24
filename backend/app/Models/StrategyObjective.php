<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a plan wants to reach. It keeps its key from version to version. */
class StrategyObjective extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'position' => 'integer'];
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
