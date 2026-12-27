<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What is done the day something is gone, and who answers for it. What it says stands in its versions. */
class EnterpriseRecoveryPlan extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseEssential, $this> */
    public function essential(): BelongsTo
    {
        return $this->belongsTo(EnterpriseEssential::class, 'essential_id');
    }

    /** @return HasMany<EnterpriseRecoveryPlanVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(EnterpriseRecoveryPlanVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }
}
