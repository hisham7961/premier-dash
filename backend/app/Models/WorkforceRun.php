<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Work\RunBook;
use App\Domain\Workforce\Work\RunSeen;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One time an employee went to work on an order. One is alive for an order at a time, and only whoever holds its
 * lease writes in it: {@see RunBook}.
 */
class WorkforceRun extends Model
{
    use KeptInAnOffice;

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const STOPPING = 'stopping';

    public const ENDED = 'ended';

    /** Not a state that is written: it says that it runs, and its lease is over. */
    public const LEFT = 'left';

    public const COMPLETED = 'completed';

    public const IN_REVIEW = 'in_review';

    public const NEEDS_ANSWER = 'needs_answer';

    public const NEEDS_APPROVAL = 'needs_approval';

    public const RETRY = 'retry';

    public const BLOCKED = 'blocked';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** Told to end for a pause, a new aim or another hand. */
    public const STOPPED = 'stopped';

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::QUEUED, 'attempt' => 0, 'said' => '{}', 'taken_up' => 0, 'seconds' => 0, 'steps_done' => 0];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'order_id' => 'integer', 'number' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'on_behalf_of' => 'integer', 'attempt' => 'integer', 'plan_version' => 'integer',
            'method_version' => 'integer', 'asks' => 'array', 'said' => 'array', 'taken_up' => 'integer', 'seconds' => 'integer', 'steps_done' => 'integer', 'steps_known' => 'integer', 'tokens' => 'integer', 'pages' => 'integer',
            'lease_until' => 'immutable_datetime', 'heard_at' => 'immutable_datetime', 'queued_at' => 'immutable_datetime', 'not_before' => 'immutable_datetime', 'began_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    public function isAlive(): bool
    {
        return $this->state !== self::ENDED;
    }

    /** Somebody works on it now, as far as anybody heard. */
    public function isHeld(): bool
    {
        return $this->lease_until !== null && $this->lease_until->isFuture();
    }

    public function seen(): RunSeen
    {
        return new RunSeen(
            (int) $this->id, $this->lease_until !== null && ! $this->isHeld() ? self::LEFT : (string) $this->state, $this->attempt, $this->isAlive() ? $this->step : null,
            $this->steps_done, $this->steps_known, $this->heard_at, $this->outcome, $this->why,
        );
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'order_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<WorkforceDeploymentVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeploymentVersion::class, 'version_id');
    }

    /** @return HasMany<WorkforceRunStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(WorkforceRunStep::class, 'run_id')->orderBy('position');
    }

    /** @return HasOne<WorkforceDeliverable, $this> */
    public function deliverable(): HasOne
    {
        return $this->hasOne(WorkforceDeliverable::class, 'run_id');
    }
}
