<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing a legal entity has to do, and who asks for it.
 *
 * The status is moved by an assessment, never by an upload: `met` needs one that concluded so and
 * has evidence, and a database trigger holds that for every writer.
 */
class ComplianceRequirement extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    /** The other party to a contract is a name, shown only to a reader who may see names. */
    protected $hidden = ['counterparty'];

    protected function casts(): array
    {
        return [
            'activity_codes' => 'array',
            'applicability_gaps' => 'array',
            'counterparty' => 'encrypted',
            'due_on' => 'date',
            'last_reviewed_on' => 'date',
            'next_review_on' => 'date',
            'document_dated_on' => 'date',
            'document_retrieved_on' => 'date',
            'approved_on' => 'date',
            'is_binding' => 'boolean',
            'retired_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** The app, service or data set it is about. */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'legal_rule_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'agreement_document_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'policy_record_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(ComplianceAssessment::class, 'compliance_requirement_id');
    }

    public function currentAssessment(): BelongsTo
    {
        return $this->belongsTo(ComplianceAssessment::class, 'current_assessment_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(ComplianceEvidence::class, 'compliance_requirement_id');
    }

    public function controls(): BelongsToMany
    {
        return $this->belongsToMany(ComplianceControl::class, 'compliance_requirement_controls')
            ->using(ComplianceRequirementControl::class)
            ->withPivot('legal_entity_id', 'linked_by')
            ->withTimestamps();
    }

    /** What the entity is asked for today: not a row whose rule has stopped governing. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('retired_at');
    }

    public function scopeApplying(Builder $query): Builder
    {
        return $query->where('applicability', RequirementVocabulary::APPLIES);
    }

    public function isDerived(): bool
    {
        return $this->origin === RequirementVocabulary::DERIVED;
    }
}
