<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one detector told of an incident on one day, with its figures and its method. A row is never changed. */
class StrategyFinding extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['titled' => 'array', 'told' => 'array', 'method' => 'array', 'look_at' => 'array', 'figures' => 'array', 'limits' => 'array', 'limitations' => 'array', 'confidence' => 'array', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date', 'data_as_of' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyIncident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(StrategyIncident::class, 'incident_id');
    }

    /** @return BelongsTo<StrategyGuardRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(StrategyGuardRun::class, 'run_id');
    }
}
