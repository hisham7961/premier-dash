<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * When something is looked at by itself: by whom, for whom, how often and on which clock, its next time and what came
 * of the last one. Written by {@see ScheduleBook}. A pause is no state of it: that is a hold, as over everything else.
 */
class WorkforceSchedule extends Model
{
    use KeptInAnOffice;

    /** Given to an employee. */
    public const WORK = 'work';

    /** A request to the Chief of Staff: at each of its times it becomes a project with a plan. */
    public const PROJECT = 'project';

    /** The look back of the office at the end of its day, made of its records and of nobody's words. */
    public const DAY_END = 'day_end';

    /** Somebody thinks it would be good. It does nothing until a person turns it on. */
    public const PROPOSED = 'proposed';

    public const ON = 'on';

    /** The rights it stood on are gone. A person may turn it on again. */
    public const STOPPED = 'stopped';

    public const ENDED = 'ended';

    /** @var list<string> */
    public const STATES = [self::PROPOSED, self::ON, self::STOPPED, self::ENDED];

    protected $guarded = ['id'];

    protected $attributes = ['does' => self::WORK, 'input' => '{}', 'priority' => 'normal', 'risk' => 'routine', 'state' => self::ON, 'missed_in_a_row' => 0, 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'on_behalf_of' => 'integer', 'last_order_id' => 'integer', 'last_project_id' => 'integer', 'proposed_by' => 'integer', 'created_by' => 'integer',
            'on_day' => 'integer', 'missed_in_a_row' => 'integer', 'lock_version' => 'integer', 'said' => 'array', 'names' => 'array', 'input' => 'array',
            'from_on' => 'immutable_date', 'state_at' => 'immutable_datetime', 'next_at' => 'immutable_datetime', 'last_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function behalf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function proposingEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'proposed_by');
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function lastOrder(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'last_order_id');
    }

    /** @return BelongsTo<WorkforceProject, $this> */
    public function lastProject(): BelongsTo
    {
        return $this->belongsTo(WorkforceProject::class, 'last_project_id');
    }

    /**
     * @param  Builder<self>  $schedules
     * @return Builder<self>
     */
    public function scopeInForce(Builder $schedules): Builder
    {
        return $schedules->where('state', self::ON);
    }

    /**
     * Those that lie still by the hand of a person, or those that do not.
     *
     * @param  Builder<self>  $schedules
     * @return Builder<self>
     */
    public function scopePaused(Builder $schedules, bool $are = true): Builder
    {
        return $schedules->whereIn('workforce_schedules.id', WorkforceHold::query()->where('scope', WorkforceHold::SCHEDULE)->whereNull('lifted_at')->whereNotNull('schedule_id')->select('schedule_id'), not: ! $are);
    }

    /** For whom it works at this moment, by number. */
    public function person(): ?int
    {
        return $this->on_behalf_of ?? $this->deployment?->responsible_user_id;
    }
}
