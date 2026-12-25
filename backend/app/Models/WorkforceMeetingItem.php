<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing that was laid before a meeting: something said, a paper, a question, an option, a disagreement, a decision,
 * an action. Written by `Talk\MeetingDesk`.
 */
final class WorkforceMeetingItem extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    /** @var list<string> */
    public const KINDS = ['said', 'evidence', 'question', 'option', 'disagreement', 'decision', 'action'];

    /** @var list<string> */
    public const STATES = ['noted', 'open', 'answered', 'proposed', 'approved', 'refused', 'given', 'withdrawn'];

    /** Where a decision is taken. Strategy is decided at the board of the strategic center, law in the legal center. */
    public const BELONGS_TO = ['here', 'strategy', 'legal'];

    protected $guarded = ['id'];

    protected $attributes = ['refs' => '[]', 'belongs_to' => 'here', 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'meeting_id' => 'integer', 'by_user_id' => 'integer', 'by_deployment_id' => 'integer', 'answers_id' => 'integer', 'to_user_id' => 'integer', 'to_deployment_id' => 'integer', 'order_id' => 'integer', 'decided_by' => 'integer', 'lock_version' => 'integer',
            'refs' => 'array', 'due_on' => 'immutable_date', 'decided_at' => 'immutable_datetime', 'words_gone_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function byPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function byEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'by_deployment_id');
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

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class);
    }
}
