<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A department of an office, under another or under none. To lead one gives no right. */
class WorkforceDepartment extends Model
{
    use KeptInAnOffice;

    protected $guarded = ['id'];

    protected $attributes = ['lock_version' => 1];

    protected function casts(): array
    {
        return ['lock_version' => 'integer', 'archived_at' => 'immutable_datetime', 'position' => 'integer'];
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'lead_deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id')->withTrashed();
    }

    /** @return HasMany<WorkforceDeployment, $this> */
    public function deployments(): HasMany
    {
        return $this->hasMany(WorkforceDeployment::class, 'department_id');
    }
}
