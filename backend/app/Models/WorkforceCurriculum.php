<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an office asks to be known beside what the role asks for. It adds and never takes away. Written by `Academy\OwnCurricula`. */
class WorkforceCurriculum extends Model
{
    use KeptInAnOffice;

    protected $table = 'workforce_curricula';

    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const ENDED = 'ended';

    /** @var list<string> */
    public const STATES = ['draft', 'approved', 'ended'];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::DRAFT, 'version' => 1, 'knows' => '[]', 'materials' => '[]', 'exercises' => '[]', 'comes_first' => '[]', 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'department_id' => 'integer', 'deployment_id' => 'integer', 'made_by' => 'integer', 'approved_by' => 'integer', 'ended_by' => 'integer', 'version' => 'integer', 'lock_version' => 'integer', 'approved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
            'replaces_id' => 'integer', 'knows' => 'array', 'materials' => 'array', 'exercises' => 'array', 'comes_first' => 'array', 'holds_days' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(WorkforceDepartment::class, 'department_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }
}
