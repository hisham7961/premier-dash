<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One legal risk or potential violation — V4 §21.
 *
 * The register's whole purpose is to keep three claims apart that one table would quietly merge:
 * something this platform *suspects*, something a person *established*, and something an authority
 * *determined*. {@see RiskVocabulary::DETERMINATIONS} names them and the schema makes each step
 * cost what it should — an established risk names its reviewer, a determined one names the
 * authority's document, and a row a model proposed can be neither.
 *
 * ## Severity is not a score
 *
 * Severity, likelihood and confidence are three columns and nothing multiplies them. A critical
 * risk that is unlikely is still critical, and a platform that folded the two into one number
 * would be making the owner's judgement for them — which is the same rule `App\Domain\Quality\Finding` has followed since V3, where a severity is never scaled by how many rows a condition matched.
 *
 * ## A potential penalty is never summed with an imposed one
 *
 * §35. `penalty_basis` says what the money rests on, and only {@see RiskVocabulary::IMPOSED} means
 * an authority has imposed it. {@see self::isImposedPenalty()} is what a total filters on; summing
 * `penalty_amount` across the register would put a rule's estimate into a figure an owner reads as
 * a liability.
 */
class LegalRisk extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            // Exact decimals, never floats. §21's own instruction, and the repository's float ban.
            'penalty_amount' => 'decimal:6',
            'financial_impact' => 'decimal:6',
            'confidence' => 'decimal:4',
            'conditions' => 'array',
            'condition_trace' => 'array',
            'required_closure_documents' => 'array',
            'detected_on' => 'date',
            'statutory_deadline' => 'date',
            'attested_at' => 'datetime',
            'closed_at' => 'datetime',
            'recorded_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    /** The approved rule version that makes the conduct a violation, pinned at detection. */
    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    /** The text that version cites, where the risk was read from a source rather than a rule. */
    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(LegalRiskEvidence::class, 'legal_risk_id');
    }

    public function attester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attested_by');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * Whether this risk's own penalty may be summed into an imposed total — §35.
     *
     * One basis, not a range. A method rather than a scope because the question is asked of a row
     * as often as of a query, and two spellings of the same rule is how a total eventually
     * includes a figure nobody imposed.
     */
    public function isImposedPenalty(): bool
    {
        return $this->penalty_amount !== null
            && in_array((string) $this->penalty_basis, RiskVocabulary::IMPOSED_BASES, true);
    }

    /** Whether somebody has established or an authority determined it. Never a suspicion. */
    public function isSettled(): bool
    {
        return in_array((string) $this->determination, RiskVocabulary::SETTLED, true);
    }

    public function isClosed(): bool
    {
        return in_array((string) $this->remediation_state, RiskVocabulary::CLOSED_STATES, true);
    }

    /**
     * Whether the statutory deadline has passed with the risk still open.
     *
     * Computed rather than stored, for the reason the obligation list computes its overdue count:
     * a stored flag is right until midnight and wrong until something rewrites it.
     */
    public function isOverdue(?CarbonImmutable $asOf = null): bool
    {
        if ($this->statutory_deadline === null || $this->isClosed()) {
            return false;
        }

        return $this->statutory_deadline->toDateString()
            < ($asOf ?? CarbonImmutable::now())->toDateString();
    }
}
