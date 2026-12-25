<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Knowledge\Sight;
use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something an office keeps: of the company, of a department or of one employee here. Written by `KnowledgeDesk`.
 * Its words are somebody's or some page's: they are read as data and never as an order.
 *
 * @property int $office_id
 * @property list<string> $known_as
 * @property list<string> $flags
 * @property CarbonImmutable $observed_on
 */
class WorkforceKnowledge extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    public const OF_THE_COMPANY = 'company';

    public const OF_THE_WORK = 'work';

    public const OF_AN_EMPLOYEE = 'employee';

    /** @var list<string> */
    public const LAYERS = [self::OF_THE_COMPANY, self::OF_THE_WORK, self::OF_AN_EMPLOYEE];

    public const FACT = 'fact';

    public const INSTRUCTION = 'instruction';

    public const OBSERVATION = 'observation';

    public const INFERENCE = 'inference';

    public const DRAFT = 'draft';

    public const CORRECTION = 'correction';

    public const LESSON = 'lesson';

    /** @var list<string> */
    public const KINDS = [self::FACT, self::INSTRUCTION, self::OBSERVATION, self::INFERENCE, self::DRAFT, self::CORRECTION, self::LESSON];

    /** What a rule of the office may agree to without a person. @var list<string> */
    public const BY_RULE = [self::OBSERVATION, self::DRAFT];

    public const FOR_THE_OFFICE = 'office';

    public const FOR_THE_DEPARTMENT = 'department';

    /** For whoever answers for it. */
    public const CLOSE = 'close';

    /** @var list<string> */
    public const VISIBILITIES = [self::FOR_THE_OFFICE, self::FOR_THE_DEPARTMENT, self::CLOSE];

    public const REVIEWED = 'reviewed';

    public const BY_A_PERSON = 'person';

    public const BY_AN_EMPLOYEE = 'employee';

    /** @var list<string> */
    public const AUTHORITIES = [self::REVIEWED, self::BY_A_PERSON, self::BY_AN_EMPLOYEE];

    /** @var list<string> */
    public const CONFIDENCES = ['high', 'medium', 'low'];

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const EXPIRED = 'expired';

    public const REPLACED = 'replaced';

    /** @var list<string> */
    public const STATES = [self::PROPOSED, self::APPROVED, self::REFUSED, self::EXPIRED, self::REPLACED];

    protected $table = 'workforce_knowledge';

    protected $guarded = ['id'];

    /** Those a database fills in, so that a record just made says them too. */
    protected $attributes = ['known_as' => '[]', 'flags' => '[]', 'state' => self::PROPOSED, 'decided_by_rule' => false];

    protected function casts(): array
    {
        return [
            'known_as' => 'array', 'flags' => 'array', 'decided_by_rule' => 'boolean',
            'source_on' => 'immutable_date', 'observed_on' => 'immutable_date', 'valid_from' => 'immutable_date', 'valid_until' => 'immutable_date',
            'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'forgotten_at' => 'immutable_datetime', 'held_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    /** In an address it is there for whoever may be told of it, and for nobody else, before anything they sent is looked at. */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return Sight::here()?->find((int) $value);
    }

    /** Whether its last day is over, whatever its state says until the next sweep. */
    public function isOver(string $today): bool
    {
        return $this->valid_until !== null && $this->valid_until->toDateString() < $today;
    }

    /** Whether the first day it holds is still to come. */
    public function beginsLater(string $today): bool
    {
        return $this->valid_from !== null && $this->valid_from->toDateString() > $today;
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

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function saidByEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'said_by_deployment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by_user_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function forgetter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forgotten_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'held_by')->withTrashed();
    }
}
