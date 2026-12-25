<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody answered to a proposal of staff, with what it said to them then. The proposal itself is worked out at each reading. */
class WorkforceStaffingProposal extends Model
{
    use KeptInAnOffice;

    public const PUT_ASIDE = 'put_aside';

    public const TAKEN_UP = 'taken_up';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'reasons' => 'array', 'said' => 'array', 'answered_at' => 'immutable_datetime', 'taken_back_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }
}
