<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One decision to turn a part of the centre on or off for everybody, or for whoever is in one place.
 *
 * Kept as it was taken. How things are is on {@see LegalModuleSwitch}, and one entity's own decisions
 * are on {@see LegalEntityModuleDecision}.
 */
class LegalModuleDecision extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jurisdiction_id' => 'integer', 'is_on' => 'boolean', 'stops_estimates' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
