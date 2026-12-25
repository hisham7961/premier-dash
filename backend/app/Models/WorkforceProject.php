<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Plans\ProjectDesk;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something that takes more than one piece of work: who asked, how far it is, the plan it goes by and what was
 * decided on it. The work itself stands on the board under `whole_id`. Written by {@see ProjectDesk} and what it calls alone.
 */
class WorkforceProject extends Model
{
    use KeptInAnOffice;

    /** Something is still asked, or nobody has a plan yet that could be carried out. */
    public const PLANNING = 'planning';

    /** The plan waits for somebody's yes. */
    public const PROPOSED = 'proposed';

    public const RUNNING = 'running';

    /** What it cannot do without failed, was refused or waits for a person. */
    public const STUCK = 'stuck';

    /** The joined result is there and somebody decides. */
    public const TO_DECIDE = 'to_decide';

    public const COMPLETED = 'completed';

    public const REFUSED = 'refused';

    public const CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATES = [self::PLANNING, self::PROPOSED, self::RUNNING, self::STUCK, self::TO_DECIDE, self::COMPLETED, self::REFUSED, self::CANCELLED];

    /** @var list<string> */
    public const OPEN = [self::PLANNING, self::PROPOSED, self::RUNNING, self::STUCK, self::TO_DECIDE];

    /** @var list<string> */
    public const UNDER_WAY = [self::RUNNING, self::STUCK];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::PLANNING, 'language' => 'ar', 'priority' => 'normal', 'risk' => 'routine', 'decides' => 'none', 'led_to' => '[]', 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'chief_id' => 'integer', 'asked_by' => 'integer', 'responsible_user_id' => 'integer', 'plan_id' => 'integer', 'whole_id' => 'integer', 'result_id' => 'integer',
            'decided_by' => 'integer', 'outcome_by' => 'integer', 'came_from_id' => 'integer', 'lock_version' => 'integer', 'led_to' => 'array',
            'due_on' => 'immutable_date', 'look_on' => 'immutable_date', 'state_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'outcome_at' => 'immutable_datetime',
        ];
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** @return BelongsTo<WorkforceOffice, $this> */
    public function office(): BelongsTo
    {
        return $this->belongsTo(WorkforceOffice::class, 'office_id');
    }

    /** @return BelongsTo<WorkforcePlan, $this> the version it goes by */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(WorkforcePlan::class, 'plan_id');
    }

    /** @return HasMany<WorkforcePlan, $this> */
    public function plans(): HasMany
    {
        return $this->hasMany(WorkforcePlan::class, 'project_id');
    }

    /** @return BelongsTo<WorkforceOrder, $this> the work all the parts stand under */
    public function whole(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'whole_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> who brings it together */
    public function chief(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'chief_id');
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> who said what became of it */
    public function witness(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outcome_by')->withTrashed();
    }
}
