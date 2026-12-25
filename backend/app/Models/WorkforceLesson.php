<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was recommended, what was decided, what came of it and what would be better. It holds in its office, and only once an approval adopted it. Written by `Academy\LessonDesk`. */
class WorkforceLesson extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    public const DRAFT = 'draft';

    public const REVIEWED = 'reviewed';

    public const PROPOSED = 'proposed';

    public const ADOPTED = 'adopted';

    public const REFUSED = 'refused';

    public const ENDED = 'ended';

    /** @var list<string> */
    public const STATES = ['draft', 'reviewed', 'proposed', 'adopted', 'refused', 'ended'];

    /** How sure it is that the one came of the other. */
    /** @var list<string> */
    public const CAUSES = ['sure', 'likely', 'unclear', 'something_else'];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::DRAFT, 'assumed' => '[]', 'written_by' => '[]', 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'order_id' => 'integer', 'deliverable_id' => 'integer', 'deployment_id' => 'integer', 'department_id' => 'integer', 'decision_id' => 'integer', 'made_by' => 'integer', 'reviewed_by' => 'integer', 'approval_id' => 'integer', 'settled_by' => 'integer',
            'knowledge_id' => 'integer', 'lock_version' => 'integer', 'assumed' => 'array', 'written_by' => 'array', 'source' => 'array', 'decided_on' => 'immutable_date', 'observed_on' => 'immutable_date', 'reviewed_at' => 'immutable_datetime', 'settled_at' => 'immutable_datetime',
        ];
    }

    /** @return list<int> everybody whose words it holds: none of them adopts it */
    public function writers(): array
    {
        return array_values(array_unique([(int) $this->made_by, ...array_map(intval(...), $this->written_by)]));
    }

    /** @return list<int> */
    public function writersWith(User $by): array
    {
        return array_values(array_unique([...$this->writers(), (int) $by->id]));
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
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by')->withTrashed();
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }
}
