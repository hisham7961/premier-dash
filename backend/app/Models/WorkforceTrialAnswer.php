<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One exercise of a trial: what was expected and what came, point by point. Added once and never changed. */
class WorkforceTrialAnswer extends Model
{
    use KeptInAnOffice;

    public $timestamps = false;

    public const RIGHT = 'right';

    public const WRONG = 'wrong';

    public const NOT_RUN = 'not_run';

    /** @var list<string> */
    public const STATES = ['right', 'wrong', 'not_run'];

    protected $guarded = ['id'];

    protected $attributes = ['points' => '[]', 'took_ms' => 0];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'trial_id' => 'integer', 'position' => 'integer', 'exercise_id' => 'integer', 'exercise_version' => 'integer', 'points' => 'array', 'took_ms' => 'integer',
        ];
    }

    /** @return BelongsTo<WorkforceTrial, $this> */
    public function trial(): BelongsTo
    {
        return $this->belongsTo(WorkforceTrial::class, 'trial_id');
    }
}
