<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One look of one guardian: over which days, how the sources stood, and what each question came to. */
class StrategyGuardRun extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const PARTLY = 'partly';

    public const HELD = 'held';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['heard' => 'array', 'coverage' => 'array', 'checks' => 'array', 'counts' => 'array', 'guardian_version' => 'integer', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date', 'ahead_to' => 'immutable_date', 'data_as_of' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyGuardian, $this> */
    public function watcher(): BelongsTo
    {
        return $this->belongsTo(StrategyGuardian::class, 'guardian_id');
    }
}
