<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody said of a result, and what a second person made of it. The result stays as it was. Written by `Academy\FeedbackDesk`. */
class WorkforceFeedback extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    protected $table = 'workforce_feedback';

    public const OPEN = 'open';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    /** @var list<string> */
    public const STATES = ['open', 'accepted', 'rejected'];

    /** @var list<string> */
    public const VERDICTS = ['useful', 'not_useful', 'wrong', 'incomplete'];

    /** @var list<string> */
    public const BECAME = ['nothing', 'correction', 'exercise', 'terms'];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::OPEN, 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'order_id' => 'integer', 'deliverable_id' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'said_by' => 'integer', 'reviewed_by' => 'integer', 'knowledge_id' => 'integer', 'new_version_id' => 'integer',
            'lock_version' => 'integer', 'said_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'order_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sayer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
