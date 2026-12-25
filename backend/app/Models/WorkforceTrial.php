<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a version was tried on, when and by which curriculum, and how it did. What came of it is never changed: the database refuses. Written by `Academy\TrialDesk`. */
class WorkforceTrial extends Model
{
    use KeptInAnOffice;

    public $timestamps = false;

    public const ASKED = 'asked';

    public const RUNNING = 'running';

    public const ENDED = 'ended';

    public const NOT_RUN = 'not_run';

    /** @var list<string> */
    public const STATES = ['asked', 'running', 'ended', 'not_run'];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::ASKED, 'is_whole' => true, 'asked' => '[]', 'covers' => '[]', 'right_count' => 0, 'wrong_count' => 0, 'not_run_count' => 0];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'feedback_id' => 'integer', 'asked_by' => 'integer', 'is_whole' => 'boolean', 'passed' => 'boolean', 'asked' => 'array', 'covers' => 'array',
            'right_count' => 'integer', 'wrong_count' => 'integer', 'not_run_count' => 'integer', 'asked_at' => 'immutable_datetime', 'began_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'holds_until' => 'immutable_date',
        ];
    }

    /** @return HasMany<WorkforceTrialAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(WorkforceTrialAnswer::class, 'trial_id')->orderBy('position');
    }

    /** @return BelongsTo<WorkforceDeploymentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeploymentVersion::class, 'version_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }
}
