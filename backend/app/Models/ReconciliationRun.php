<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One bounded, resumable pass-set of V3 §31's financial reconciliation.
 *
 * `cursor` is where the last pass stopped — the index into the work list, which the next pass picks
 * up from. A run that is interrupted loses one pass's reads and not the comparison.
 */
class ReconciliationRun extends Model
{
    public const RUNNING = 'running';

    public const COMPLETE = 'complete';

    public const FAILED = 'failed';

    public const STOPPED = 'stopped';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cursor' => 'array',
            'units_total' => 'integer',
            'units_done' => 'integer',
            'passes' => 'integer',
            'source_reads' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
