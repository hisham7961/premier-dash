<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Days on which a target is not asked, and why. */
class EnterpriseTargetException extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_day' => 'immutable_date', 'until_day' => 'immutable_date', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseTarget, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(EnterpriseTarget::class, 'enterprise_target_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
