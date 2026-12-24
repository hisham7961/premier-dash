<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A plan of one company. What it says stands in its versions, and one of them is in force at the most. */
class StrategyPlan extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DRAFT = 'draft';

    public const IN_FORCE = 'in_force';

    /** Another plan to the same end was approved. */
    public const REPLACED = 'replaced';

    public const ENDED = 'ended';

    public const STATES = [self::DRAFT, self::IN_FORCE, self::REPLACED, self::ENDED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['question' => 'array', 'decided_at' => 'immutable_datetime'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(StrategyPlanVersion::class);
    }

    public function inForce(): BelongsTo
    {
        return $this->belongsTo(StrategyPlanVersion::class, 'in_force_version_id');
    }

    public function insteadOf(): BelongsTo
    {
        return $this->belongsTo(StrategyPlan::class, 'instead_of_id');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
