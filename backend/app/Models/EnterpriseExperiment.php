<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a company tried in its advertising: the question, what would show it, what was changed, who was left out and
 * how, and what was seen. It is carried out by people at the platform and never from here.
 */
class EnterpriseExperiment extends Model
{
    use LegalEntityScoped;

    public const DRAFTED = 'drafted';

    public const RUNNING = 'running';

    public const ENDED = 'ended';

    public const READ = 'read';

    public const STATES = [self::DRAFTED, self::RUNNING, self::ENDED, self::READ];

    /** Nobody was left out. */
    public const NONE = 'none';

    /** The days before stand for those left out. */
    public const BEFORE = 'before';

    /** Others were left out, and a person or a rule chose them. */
    public const CHOSEN = 'chosen';

    /** Chance alone decided who was left out. */
    public const CHANCE = 'chance';

    public const CONTROLS = [self::NONE, self::BEFORE, self::CHOSEN, self::CHANCE];

    public const RANDOMISED = 'randomised';

    public const OBSERVED = 'observed';

    public const RESULTS = [self::RANDOMISED, self::OBSERVED];

    public const VERDICTS = ['more', 'less', 'no_difference', 'too_little', 'not_compared'];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'planned_until' => 'immutable_date', 'left_out_percent' => 'integer', 'groups' => 'array', 'measured' => 'array', 'decision_id' => 'integer', 'written_by' => 'integer', 'read_by' => 'integer',
            'read_at' => 'immutable_datetime', 'planned_at' => 'immutable_datetime', 'lock_version' => 'integer',
        ];
    }

    /** Whether it was ended before the last day that was planned. */
    public function hasEndedEarly(): bool
    {
        return $this->planned_until !== null && $this->ends_on !== null && $this->ends_on->lessThan($this->planned_until);
    }

    /** @return BelongsTo<StrategyDecision, $this> */
    public function decision(): BelongsTo
    {
        return $this->belongsTo(StrategyDecision::class, 'decision_id');
    }

    /** @return BelongsTo<User, $this> */
    public function writtenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function readBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by')->withTrashed();
    }
}
