<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That recommendations of one kind were marked as wrong so often that they are told as less sure, once somebody agreed. */
class StrategyCalibration extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $table = 'strategy_calibrations';

    protected $attributes = ['state' => self::SUGGESTED];

    public const SUGGESTED = 'suggested';

    public const IN_FORCE = 'in_force';

    public const DISMISSED = 'dismissed';

    public const ENDED = 'ended';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['counts' => 'array', 'mark_ids' => 'array', 'reviewed_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
