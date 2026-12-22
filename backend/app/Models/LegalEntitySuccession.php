<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One company's business passing to another, by a purchase or a merger.
 *
 * A link and nothing more. The company that went keeps every row it had, and nothing of it is
 * counted again under the one that took it over.
 */
class LegalEntitySuccession extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_entity_successions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_on' => 'date', 'recorded_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('withdrawn_at');
    }

    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** Read through the reader's own scope, so a company they do not hold is not named to them. */
    public function successor(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'successor_id');
    }

    public function act(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'legal_governance_act_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
