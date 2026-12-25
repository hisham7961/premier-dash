<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something one member of an office tells another about a piece of work, a project, a department or a meeting. Results
 * are named by their number and never copied into it. Written by `Talk\Messages`, and not rewritten.
 */
final class WorkforceMessage extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    public const REQUEST = 'request';

    /** @var list<string> */
    public const KINDS = [self::REQUEST, 'answer', 'evidence', 'clarification', 'review', 'escalation', 'handover', 'note'];

    /** What one can be about, by its column. */
    public const ABOUT = ['order' => 'order_id', 'project' => 'project_id', 'department' => 'department_id', 'meeting' => 'meeting_id'];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $attributes = ['refs' => '[]'];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'order_id' => 'integer', 'project_id' => 'integer', 'department_id' => 'integer', 'meeting_id' => 'integer', 'from_user_id' => 'integer', 'from_deployment_id' => 'integer', 'on_behalf_of' => 'integer',
            'to_user_id' => 'integer', 'to_deployment_id' => 'integer', 'answers_id' => 'integer', 'asked_order_id' => 'integer', 'refs' => 'array', 'words_gone_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<WorkforceMessageRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(WorkforceMessageRead::class, 'message_id');
    }

    /** @return BelongsTo<User, $this> */
    public function fromPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function fromEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'from_deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function behalf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function toPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function toEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'to_deployment_id');
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class);
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function askedOrder(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'asked_order_id');
    }

    /** @return BelongsTo<WorkforceDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(WorkforceDepartment::class);
    }

    /** @return BelongsTo<WorkforceMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(WorkforceMeeting::class);
    }
}
