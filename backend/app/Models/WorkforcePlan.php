<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Work\PlanDraft;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of the plan of a project. What it says is never rewritten; whether it was accepted is written beside it. */
class WorkforcePlan extends Model
{
    use KeptInAnOffice;

    /** Something is missing: an answer, or somebody for a step it cannot do without. */
    public const ASKS = 'asks';

    public const PROPOSED = 'proposed';

    public const ACCEPTED = 'accepted';

    public const REPLACED = 'replaced';

    public const REFUSED = 'refused';

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::ASKS, 'made_by' => 'rules'];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'project_id' => 'integer', 'number' => 'integer', 'user_id' => 'integer', 'accepted_by' => 'integer', 'approval_id' => 'integer', 'content' => 'array', 'accepted_at' => 'immutable_datetime',
        ];
    }

    public function draft(): PlanDraft
    {
        return PlanDraft::read($this->content, $this->made_by);
    }

    /** @return BelongsTo<WorkforceProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(WorkforceProject::class, 'project_id');
    }

    /** @return HasMany<WorkforcePlanStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(WorkforcePlanStep::class, 'plan_id')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function accepter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by')->withTrashed();
    }
}
