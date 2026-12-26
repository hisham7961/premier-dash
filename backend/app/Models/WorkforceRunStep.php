<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\ResultOfASkill;
use App\Http\Support\WorkforceWorkView;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a run, written before it begins and when it ends. That it was made is told to whoever may open the
 * work. What came out of it is told only to who holds `rests_on`: {@see WorkforceWorkView}.
 */
class WorkforceRunStep extends Model
{
    use KeptInAnOffice;

    public const WAITING = 'waiting';

    public const RUNNING = 'running';

    public const DONE = 'done';

    /** Made in an earlier run and still right. */
    public const KEPT = 'kept';

    public const SKIPPED = 'skipped';

    public const ASKS = 'asks';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    public const STOPPED = 'stopped';

    /** Cut off in the middle of something that leaves a record behind. A person looks before it is made again. */
    public const UNCLEAR = 'unclear';

    /** Stood still until somebody agrees. Kept as `refused` with that reason, since nothing was done; nobody refused it. */
    public const WANTS_A_YES = 'needs_approval';

    /** @var list<string> nothing more comes of it in this run, and the next may begin */
    public const BEHIND = [self::DONE, self::KEPT, self::SKIPPED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::WAITING, 'input' => '{}', 'rests_on' => '[]', 'tries' => 0, 'may_be_missing' => false];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'run_id' => 'integer', 'position' => 'integer', 'title' => 'array', 'skill_version' => 'integer', 'may_be_missing' => 'boolean', 'input' => 'array', 'result' => 'array', 'rests_on' => 'array',
            'kept_from' => 'integer', 'tries' => 'integer', 'tokens' => 'integer', 'pages' => 'integer', 'began_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    /** Its state as a reader is told of it. */
    public function stands(): string
    {
        return $this->state === self::REFUSED && $this->why === self::WANTS_A_YES ? self::WANTS_A_YES : $this->state;
    }

    /** What the skill gave back, or null where it has given nothing. */
    public function given(): ?SkillResult
    {
        return $this->result === null || $this->kind !== 'skill' ? null : ResultOfASkill::read($this->result);
    }

    /** @return BelongsTo<WorkforceRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(WorkforceRun::class, 'run_id');
    }
}
