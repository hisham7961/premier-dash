<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One figure as it was forecast, and what it came to when its days were over. */
class StrategyForecast extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const WAITING = 'waiting';

    public const CHECKED = 'checked';

    public const UNKNOWN = 'unknown';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expected' => 'array', 'low' => 'array', 'high' => 'array', 'past' => 'array', 'limitations' => 'array', 'actual' => 'array', 'waits' => 'array', 'made_on' => 'immutable_date', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date', 'observations' => 'integer', 'folds' => 'integer', 'was_within' => 'boolean', 'checked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyGuardian, $this> */
    public function watcher(): BelongsTo
    {
        return $this->belongsTo(StrategyGuardian::class, 'guardian_id');
    }
}
