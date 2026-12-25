<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Work\Results;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of what came out of a piece of work. What it says is never rewritten; whether it counts is written
 * beside it by {@see Results} alone. `needs` are the rights everything in it rests on.
 */
class WorkforceDeliverable extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    /** Written, and nobody has passed it. */
    public const MADE = 'made';

    public const IN_REVIEW = 'in_review';

    /** Checked, looked at by whoever had to, and counts. */
    public const PASSED = 'passed';

    public const SENT_BACK = 'sent_back';

    public const REFUSED = 'refused';

    /** It came after the work was called off or changed. */
    public const KEPT_BACK = 'kept_back';

    /** @var list<string> */
    public const STATES = [self::MADE, self::IN_REVIEW, self::PASSED, self::SENT_BACK, self::REFUSED, self::KEPT_BACK];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::MADE, 'form' => 'answer', 'review' => 'none', 'checks' => '[]'];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'order_id' => 'integer', 'run_id' => 'integer', 'number' => 'integer', 'content' => 'array', 'plan_version' => 'integer', 'deployment_id' => 'integer', 'version_id' => 'integer', 'review_id' => 'integer',
            'checks' => 'array', 'checked_at' => 'immutable_datetime', 'settled_at' => 'immutable_datetime', 'settled_by_user_id' => 'integer', 'settled_by_deployment_id' => 'integer',
        ];
    }

    public function result(): WorkResult
    {
        return WorkResult::read($this->content);
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'order_id');
    }

    /** @return BelongsTo<WorkforceRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(WorkforceRun::class, 'run_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> who made it */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<WorkforceDeploymentVersion, $this> by which terms */
    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeploymentVersion::class, 'version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function settledByEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'settled_by_deployment_id');
    }
}
