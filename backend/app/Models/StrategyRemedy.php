<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One way to go on from an incident, doing nothing among them, and what came of it. */
class StrategyRemedy extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_remedies';

    protected $attributes = ['measure_of' => '{}', 'assumptions' => '[]', 'simulated' => '[]', 'beside' => '[]', 'state' => self::OFFERED, 'version' => 1];

    public const OFFERED = 'offered';

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const UNDERWAY = 'underway';

    public const DONE = 'done';

    public const MEASURED = 'measured';

    public const DROPPED = 'dropped';

    public const STATES = [self::OFFERED, self::WAITING, self::APPROVED, self::REFUSED, self::UNDERWAY, self::DONE, self::MEASURED, self::DROPPED];

    public const NOTHING = 'nothing';

    public const LIGHT = 'light';

    public const MATERIAL = 'material';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['titled' => 'array', 'told' => 'array', 'expected' => 'array', 'assumptions' => 'array', 'simulated' => 'array', 'cost' => 'array', 'benefit' => 'array', 'cost_at' => 'immutable_datetime', 'measure_of' => 'array', 'before' => 'array', 'after' => 'array', 'change' => 'array', 'beside' => 'array', 'asked' => 'array', 'waits' => 'array', 'rank' => 'integer', 'version' => 'integer', 'measure_days' => 'integer', 'due_on' => 'immutable_date', 'started_on' => 'immutable_date', 'done_on' => 'immutable_date', 'measure_on' => 'immutable_date', 'measured_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StrategyIncident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(StrategyIncident::class, 'incident_id');
    }

    /** @return BelongsTo<User, $this> */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    /** @return BelongsTo<User, $this> */
    public function costBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cost_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }
}
