<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One model's pass over the evaluation corpus — V3 §40.
 *
 * A comparison is several of these sharing a `batch_key`. See the migration for why a run is one
 * model rather than one comparison, and why the corpus version travels with the score.
 */
class AiBenchmarkRun extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETE = 'complete';

    public const FAILED = 'failed';

    public const STOPPED = 'stopped';

    /** A run in one of these is finished and will not be picked up again. */
    public const SETTLED = [self::COMPLETE, self::FAILED, self::STOPPED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'provider_is_local' => 'boolean',
            'provider_settings' => 'array',
            'categories' => 'array',
            'company_ids' => 'array',
            'measures' => 'array',
            'by_category' => 'array',
            'budget_micros' => 'integer',
            'spent_micros' => 'integer',
            'cases_total' => 'integer',
            'cases_run' => 'integer',
            'cases_passed' => 'integer',
            'cases_failed' => 'integer',
            'cases_skipped' => 'integer',
            'authorised_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    public function cases(): HasMany
    {
        return $this->hasMany(AiBenchmarkCase::class);
    }

    public function isSettled(): bool
    {
        return in_array($this->state, self::SETTLED, true);
    }

    /** What is left of the budget, in micros of the account currency. */
    public function budgetLeftMicros(): int
    {
        return max(0, $this->budget_micros - $this->spent_micros);
    }

    public function budgetSpent(): bool
    {
        return $this->budget_micros > 0 && $this->spent_micros >= $this->budget_micros;
    }
}
