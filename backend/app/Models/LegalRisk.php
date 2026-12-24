<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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
            'penalty_low' => 'decimal:6',
            'penalty_high' => 'decimal:6',
            'financial_impact' => 'decimal:6',
            'confidence' => 'decimal:4',
            'conditions' => 'array',
            'citations' => 'array',
            'condition_trace' => 'array',
            'required_closure_documents' => 'array',
            'detected_on' => 'date',
            'statutory_deadline' => 'date',
            'attested_at' => 'datetime',
            'closed_at' => 'datetime',
            'recorded_at' => 'datetime',
            'responsible_named_at' => 'datetime',
            'penalty_imposed_on' => 'date',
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

    /** The duty whose breach this penalty punishes — R4.13's "naming the triggering obligation". */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    /** The text that version cites, where the risk was read from a source rather than a rule. */
    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    /** The approved rule the penalty was worked out from, where it was worked out at all. */
    public function penaltyRuleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'penalty_rule_version_id');
    }

    public function penaltyEstimates(): HasMany
    {
        return $this->hasMany(LegalPenaltyEstimate::class, 'legal_risk_id');
    }

    /** What a second person agreed to when this was closed. */
    public function closureApproval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'closure_approval_id');
    }

    /** What authorities decided about its fine, the later ones after the earlier. */
    public function fines(): HasMany
    {
        return $this->hasMany(LegalRiskFine::class, 'legal_risk_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(LegalRiskEvidence::class, 'legal_risk_id');
    }

    public function attester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attested_by')->withTrashed();
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** What was corrected on it since, each with why. */
    public function corrections(): HasMany
    {
        return $this->hasMany(LegalRiskChange::class, 'legal_risk_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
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

    /**
     * The day its penalty is counted on, and converted at the rate of: the day an authority decided it,
     * and until then the day the risk was found.
     */
    public function countedOn(): ?CarbonImmutable
    {
        $on = $this->penalty_imposed_on ?? $this->detected_on;

        return $on === null ? null : CarbonImmutable::parse($on);
    }

    /**
     * Whether this penalty is a band the rule gives rather than a single figure — R4.13.
     *
     * A band and a point amount are exclusive at the schema, so this and {@see self::hasPenalty()}
     * answer about the same money without either having to know the other's answer.
     */
    public function isPenaltyBand(): bool
    {
        return $this->penalty_low !== null && $this->penalty_high !== null;
    }

    /** Whether any penalty figure is recorded at all, as a point or as a band. */
    public function hasPenalty(): bool
    {
        return $this->penalty_amount !== null || $this->isPenaltyBand();
    }

    /**
     * The lowest this penalty could be, and the highest, as decimal strings.
     *
     * A point amount answers with itself at both ends: a figure stated exactly is a band of width
     * nought, and saying so here means every caller works with one shape rather than branching.
     * Null where nothing is recorded — never '0', which would read as a penalty of nothing.
     *
     * @return array{0: string, 1: string}|null
     */
    public function penaltyBounds(): ?array
    {
        if ($this->isPenaltyBand()) {
            return [(string) $this->penalty_low, (string) $this->penalty_high];
        }

        if ($this->penalty_amount === null) {
            return null;
        }

        return [(string) $this->penalty_amount, (string) $this->penalty_amount];
    }

    /**
     * The risks a figure, a total or a report may be drawn from — R21.19.
     *
     * *"A draft or AI-produced risk narrative … is excluded from authoritative reads."* The same
     * line {@see LegalEntityFact::authoritative()} draws, in the same words, because it is the same
     * rule: what a model proposed is a proposal until a person says otherwise, and every figure in
     * this module is computed off this scope rather than off the table.
     *
     * Not a default scope. A compliance officer has to be able to SEE the proposals — a review
     * queue nobody can open is a queue nothing leaves — so the register lists them, marked, and
     * every figure leaves them out.
     *
     * @param  Builder<LegalRisk>  $query
     * @return Builder<LegalRisk>
     */
    public function scopeAuthoritative(Builder $query): Builder
    {
        return $query->where('provenance', '<>', 'ai_proposed');
    }

    /**
     * What a model has put forward and nobody has yet confirmed.
     *
     * @param  Builder<LegalRisk>  $query
     * @return Builder<LegalRisk>
     */
    public function scopeProposals(Builder $query): Builder
    {
        return $query->where('provenance', 'ai_proposed');
    }

    /**
     * The risks whose remediation has not stopped.
     *
     * A scope rather than a `whereNotIn` at each call site, and it earns its place twice over: it
     * is asked by the register, the heatmap and the deadline detector, and the detector lives in
     * the Notifications module, which `ARCHITECTURE.md` §2 forbids from depending on Legal. Written
     * here, the closed-state vocabulary stays in one place and reaches every caller.
     *
     * @param  Builder<LegalRisk>  $query
     * @return Builder<LegalRisk>
     */
    public function scopeStillOpen(Builder $query): Builder
    {
        return $query->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES);
    }

    /** Whether this row is a model's proposal rather than somebody's finding. */
    public function isProposal(): bool
    {
        return (string) $this->provenance === 'ai_proposed';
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
            < ($asOf ?? (new EntityClock)->today($this->loadMissing('legalEntity')->legalEntity))->toDateString();
    }
}
