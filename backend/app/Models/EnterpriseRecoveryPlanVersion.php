<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\WrittenInVersions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One version of a recovery plan with its steps, its papers and the aims that were agreed with it. */
class EnterpriseRecoveryPlanVersion extends Model
{
    use LegalEntityScoped;
    use WrittenInVersions;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'steps' => 'array', 'writers' => 'array', 'papers' => 'array', 'from_day' => 'immutable_date', 'to_day' => 'immutable_date', 'review_on' => 'immutable_date',
            'back_within_minutes' => 'integer', 'loses_at_most_minutes' => 'integer', 'decided_at' => 'immutable_datetime', 'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<EnterpriseRecoveryPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(EnterpriseRecoveryPlan::class, 'enterprise_recovery_plan_id');
    }

    /** @return HasMany<EnterpriseExercise, $this> */
    public function exercises(): HasMany
    {
        return $this->hasMany(EnterpriseExercise::class, 'version_id')->orderByDesc('on_day')->orderByDesc('id');
    }
}
