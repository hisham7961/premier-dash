<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Talk\MeetingRights;
use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What the workforce needs to know of one task. Title, state and day stand on the task; for whom, why, within
 * which limits and how far stands here. Written by `OrderBoard`.
 *
 * @property Stage $stage
 */
class WorkforceOrder extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    /** @var list<string> */
    public const KINDS = ['direct', 'delegated', 'collaborative', 'scheduled', 'event', 'review', 'approval', 'self_initiated', 'follow_up'];

    /** @var list<string> */
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /** @var list<string> */
    public const RISKS = ['routine', 'moderate', 'sensitive'];

    protected $guarded = ['id'];

    protected $attributes = ['stage' => 'requested', 'priority' => 'normal', 'risk' => 'routine', 'input' => '{}', 'expects' => '{}', 'sources' => '[]', 'limits' => '{}', 'attempts' => 0, 'plan_version' => 1, 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'stage' => Stage::class, 'input' => 'array', 'expects' => 'array', 'sources' => 'array', 'limits' => 'array',
            'due_at' => 'immutable_datetime', 'stage_at' => 'immutable_datetime', 'retry_at' => 'immutable_datetime', 'look_on' => 'immutable_date', 'due_on' => 'immutable_date',
            'office_id' => 'integer', 'task_id' => 'integer', 'parent_id' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'reviewer_user_id' => 'integer', 'reviewer_deployment_id' => 'integer', 'department_id' => 'integer', 'project_id' => 'integer', 'meeting_id' => 'integer', 'private_to' => 'integer', 'asked_by_user_id' => 'integer', 'asked_by_deployment_id' => 'integer', 'responsible_user_id' => 'integer', 'on_behalf_of' => 'integer', 'came_from_id' => 'integer', 'depth' => 'integer', 'attempts' => 'integer', 'plan_version' => 'integer', 'lock_version' => 'integer',
        ];
    }

    /**
     * What this reader may be told of: the work of a personal assistant is told to its person alone, and what a meeting
     * gave to whoever may open the meeting or has a part in that work. The engines ask without it, so that a stop and a
     * limit hold for all of it.
     *
     * @param  Builder<static>  $orders
     * @return Builder<static>
     */
    public function scopeSeenBy(Builder $orders, User $reader): Builder
    {
        return $orders->workOfTheOffice($reader)->where(static fn (Builder $any): Builder => MeetingRights::amongWork($any, $reader));
    }

    /**
     * All of it but what an assistant does for somebody else. For acts on the work of the whole office, which hand it on
     * and do not tell of it.
     *
     * @param  Builder<static>  $orders
     * @return Builder<static>
     */
    public function scopeWorkOfTheOffice(Builder $orders, User $reader): Builder
    {
        return $orders->where(static fn (Builder $any): Builder => $any->whereNull($any->qualifyColumn('private_to'))->orWhere($any->qualifyColumn('private_to'), $reader->id));
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsToMany<self, $this> what has to be finished before it */
    public function waitsFor(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'workforce_order_needs', 'order_id', 'needs_order_id')->using(WorkforceOrderNeed::class)->withPivot('kind', 'office_id')->withTimestamps();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> who does it */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<WorkforceDeploymentVersion, $this> the version it was begun with */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeploymentVersion::class, 'version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function askingEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'asked_by_deployment_id');
    }

    /** @return BelongsTo<User, $this> whose rights it is done with */
    public function behalf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> who looks at the result, where that is a person */
    public function reviewerPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function reviewerEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'reviewer_deployment_id');
    }

    /** @return BelongsTo<WorkforceDepartment, $this> the department it was given to */
    public function department(): BelongsTo
    {
        return $this->belongsTo(WorkforceDepartment::class, 'department_id');
    }

    /** @return HasMany<WorkforceOrderAim, $this> what it was for, each time that changed */
    public function aims(): HasMany
    {
        return $this->hasMany(WorkforceOrderAim::class, 'order_id')->orderBy('number');
    }

    /** @return HasMany<WorkforceOrderNote, $this> what was asked, answered and handed over on the way */
    public function notes(): HasMany
    {
        return $this->hasMany(WorkforceOrderNote::class, 'order_id')->orderBy('id');
    }

    /** When whoever has it now said that they do it, with the aim it has now, or null where they have not said so. */
    public function acceptedAt(): ?CarbonImmutable
    {
        $last = $this->notes()->whereIn('kind', [WorkforceOrderNote::ACCEPTED, WorkforceOrderNote::HANDOVER, WorkforceOrderNote::DECLINED, WorkforceOrderNote::REDIRECTED, WorkforceOrderNote::REOPENED])->reorder()->orderByDesc('id')->first(['kind', 'created_at', 'by_user_id']);

        return $last?->kind === WorkforceOrderNote::ACCEPTED ? $last->created_at : null;
    }
}
