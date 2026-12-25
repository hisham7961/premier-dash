<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A step of an accepted plan and the piece of work it became, or why the rest goes on without it. */
class WorkforcePlanStep extends Model
{
    use KeptInAnOffice;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'project_id' => 'integer', 'plan_id' => 'integer', 'order_id' => 'integer', 'kept_from' => 'integer', 'left_out_by' => 'integer', 'left_out_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'order_id');
    }

    /** @return BelongsTo<WorkforcePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(WorkforcePlan::class, 'plan_id');
    }
}
