<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * One step of forming or closing a company: how it ended, and what shows it.
 *
 * Who does it and by when is its task on the shared board. A step that an authority refused is still
 * to be done, so `refused` does not settle it.
 */
class LegalLifecycleStage extends Model
{
    use LegalEntityScoped;

    public const DONE = 'done';

    public const NOT_NEEDED = 'not_needed';

    public const REFUSED = 'refused';

    public const OUTCOMES = [self::DONE, self::NOT_NEEDED, self::REFUSED];

    protected $table = 'legal_lifecycle_stages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settled_on' => 'date', 'position' => 'integer'];
    }

    public function isSettled(): bool
    {
        return in_array($this->outcome, [self::DONE, self::NOT_NEEDED], true);
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(LegalLifecycleCase::class, 'legal_lifecycle_case_id');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(LegalEntityRegistration::class, 'legal_entity_registration_id');
    }

    public function act(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'legal_governance_act_id');
    }

    public function bankOpening(): BelongsTo
    {
        return $this->belongsTo(LegalBankOpening::class, 'legal_bank_opening_id');
    }

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by')->withTrashed();
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'subject')->orderByDesc('id');
    }
}
