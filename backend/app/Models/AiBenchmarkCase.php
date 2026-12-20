<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question of the corpus, asked of one model — V3 §40.
 *
 * The row is created queued when the run is created, which is what makes the run resumable: the
 * work list is in the database before any of it is done, so a worker that dies mid-run leaves the
 * remaining cases exactly where they were.
 *
 * `scores` holds one verdict per measure this case can speak to. A measure the case says nothing
 * about is absent rather than false, and the run's totals divide by the cases that spoke rather
 * than by every case — §40 asks for sample sizes, and a denominator that silently includes cases
 * which could not fail is how a benchmark flatters a model.
 */
class AiBenchmarkCase extends Model
{
    public const QUEUED = 'queued';

    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const ERRORED = 'errored';

    public const SKIPPED = 'skipped';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tool_matched' => 'boolean',
            'scores' => 'array',
            'figures_stated' => 'integer',
            'figures_grounded' => 'integer',
            'latency_ms' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_micros' => 'integer',
            'ran_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(AiBenchmarkRun::class, 'ai_benchmark_run_id');
    }
}
