<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A paper an office teaches its employees from. Its text is data: it gives no right and changes no rule. Written by `Academy\Materials`. */
class WorkforceMaterial extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    public const DRAFT = 'draft';

    public const READ = 'read';

    public const APPROVED = 'approved';

    public const ENDED = 'ended';

    /** @var list<string> */
    public const STATES = ['draft', 'read', 'approved', 'ended'];

    /** @var list<string> */
    public const KINDS = ['procedure', 'policy', 'standard', 'example', 'catalogue'];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::DRAFT, 'version' => 1, 'flags' => '[]', 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'department_id' => 'integer', 'deployment_id' => 'integer', 'made_by' => 'integer', 'approved_by' => 'integer', 'ended_by' => 'integer', 'version' => 'integer', 'lock_version' => 'integer', 'approved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
            'attachment_id' => 'integer', 'replaces_id' => 'integer', 'read_by' => 'integer', 'knowledge_id' => 'integer', 'flags' => 'array', 'read_at' => 'immutable_datetime', 'effective_from' => 'immutable_date', 'until' => 'immutable_date', 'former_until' => 'immutable_date',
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

    /** @return BelongsTo<AiAttachment, $this> */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(AiAttachment::class, 'attachment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by')->withTrashed();
    }
}
