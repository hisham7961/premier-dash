<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one executive put into a review, and everything a reader has to hold to be shown it.
 *
 * Its figures are kept as they were that day, each with its engine and whether it was read off a record
 * or worked out. The words around them are made when it is read, in the reader's own language.
 */
class LegalExecutiveStep extends Model
{
    use LegalEntityScoped;

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    /** Read off a record that is there. */
    public const MEASURED = 'measured';

    /** Worked out, and on no record. */
    public const ESTIMATED = 'estimated';

    public const MIXED = 'mixed';

    public const UNKNOWN = 'unknown';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'rule_version_ids' => 'array',
            'figures' => 'array',
            'findings' => 'array',
            'doubts' => 'array',
            'open' => 'array',
            'not_listed' => 'integer',
            'made' => 'array',
            'company_ids' => 'array',
            'connection_ids' => 'array',
            'permissions' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalExecutiveRun::class, 'legal_executive_run_id');
    }

    /** What the specialist said of it, kept with the rest of the asker's conversations. */
    public function message(): BelongsTo
    {
        return $this->belongsTo(AiMessage::class, 'ai_message_id');
    }

    public function isOver(): bool
    {
        return $this->state !== self::RUNNING;
    }
}
