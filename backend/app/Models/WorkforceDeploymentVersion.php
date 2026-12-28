<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an employee may do in an office and how: duties, skills, permissions, limits, budget, review. The database
 * refuses a change once it left the draft; whoever wants another writes a new one.
 */
class WorkforceDeploymentVersion extends Model
{
    use KeptInAnOffice;

    public const DRAFT = 'draft';

    public const TESTING = 'testing';

    public const IN_REVIEW = 'in_review';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const REPLACED = 'replaced';

    /** @var list<string> */
    /** Still on its way: another one is not begun before this one is decided. */
    public const OPEN = [self::DRAFT, self::TESTING, self::IN_REVIEW];

    public const STATES = [self::DRAFT, self::TESTING, self::IN_REVIEW, self::APPROVED, self::REFUSED, self::REPLACED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::DRAFT, 'terms' => '{}', 'written_by' => '[]'];

    protected function casts(): array
    {
        return ['terms' => 'array', 'written_by' => 'array', 'office_id' => 'integer', 'number' => 'integer', 'approved_at' => 'immutable_datetime', 'effective_at' => 'immutable_datetime'];
    }

    /** @return list<int> everybody whose words it holds, whoever made it first */
    public function writers(): array
    {
        return array_values(array_unique([(int) $this->made_by, ...array_map(intval(...), $this->written_by)]));
    }

    /** @return list<int> the same, for what goes on from it; words that were approved are the office's and nobody's */
    public function writersUnapproved(): array
    {
        return $this->approved_at === null ? $this->writers() : [];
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
