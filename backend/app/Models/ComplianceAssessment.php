<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a named person concluded about a requirement, on which day and against which policy.
 *
 * A record of a judgement, so it is added to and never edited: a trigger refuses the edit.
 */
class ComplianceAssessment extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'assessed_on' => 'date',
            'recorded_at' => 'datetime',
        ];
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(ComplianceRequirement::class, 'compliance_requirement_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by')->withTrashed();
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'policy_record_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(ComplianceEvidence::class, 'compliance_assessment_id');
    }
}
