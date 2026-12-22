<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The one thing a decision to expand led to: a new company, a place, or a registration.
 *
 * It belongs to the company that decided. What it points at has a record of its own and is not
 * touched by being pointed at.
 */
class LegalGovernanceOutcome extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_governance_outcomes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    public function act(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'legal_governance_act_id');
    }

    /** Read through the reader's own scope, so a company they do not hold is not named to them. */
    public function plannedEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'planned_entity_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(LegalEntityEstablishment::class, 'legal_entity_establishment_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(LegalEntityRegistration::class, 'legal_entity_registration_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
