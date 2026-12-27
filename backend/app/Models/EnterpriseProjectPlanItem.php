<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing a plan promises: what would show that it is done, and from which step on it counts. That it was seen in
 * production is said by a person, with how they saw it.
 */
class EnterpriseProjectPlanItem extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['weight' => 'integer', 'shown_by' => 'array', 'seen_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseProjectPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(EnterpriseProjectPlan::class, 'enterprise_project_plan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function seenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seen_by')->withTrashed();
    }
}
