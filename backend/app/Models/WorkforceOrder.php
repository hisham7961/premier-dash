<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Orders\Stage;
use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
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

    protected $attributes = ['stage' => 'requested', 'priority' => 'normal', 'risk' => 'routine', 'input' => '{}', 'expects' => '{}', 'sources' => '[]', 'limits' => '{}'];

    protected function casts(): array
    {
        return [
            'stage' => Stage::class, 'input' => 'array', 'expects' => 'array', 'sources' => 'array', 'limits' => 'array',
            'due_at' => 'immutable_datetime', 'stage_at' => 'immutable_datetime', 'retry_at' => 'immutable_datetime', 'look_on' => 'immutable_date',
            'office_id' => 'integer', 'on_behalf_of' => 'integer', 'came_from_id' => 'integer', 'depth' => 'integer', 'attempts' => 'integer', 'plan_version' => 'integer', 'lock_version' => 'integer',
        ];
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
}
