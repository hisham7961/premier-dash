<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One model in a profile's order of preference.
 *
 * Position 1 is the primary; everything after it is a fallback. A fallback is a step like any
 * other and is bound by exactly the same ceiling, which is the whole point of modelling it
 * this way rather than as a separate "fallback model" column that a check might miss.
 */
class AiRoutingStep extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** @return BelongsTo<AiRoutingProfile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(AiRoutingProfile::class, 'ai_routing_profile_id');
    }

    /** @return BelongsTo<AiModel, $this> */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }
}
