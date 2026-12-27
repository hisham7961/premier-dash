<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A plan that was played through, or needed in earnest: what was done, what was found, what follows. It is never changed. */
class EnterpriseExercise extends Model
{
    use LegalEntityScoped;

    public const TABLETOP = 'tabletop';

    public const KINDS = [self::TABLETOP, 'partly', 'whole', 'for_real'];

    public const OUTCOMES = ['held', 'partly', 'not_held'];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['on_day' => 'immutable_date', 'took_minutes' => 'integer', 'papers' => 'array', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseRecoveryPlanVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(EnterpriseRecoveryPlanVersion::class, 'version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
