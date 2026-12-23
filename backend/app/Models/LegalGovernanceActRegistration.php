<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * What an authority did about a governance act — the world half, kept apart from the decision.
 *
 * §18 asks for *"proof of external registration"*, and this is it: who the counterpart was, on what
 * date, under what reference, and what instrument they issued. Saying the world moved takes all four
 * — `legal_governance_act_registrations_registration_names_its_authority_and_reference` refuses
 * `outcome = 'registered'` without a date, a named counterpart, a non-blank reference and an
 * instrument kind. That is not a flag a workflow can set: it is *name the registrar, transcribe
 * their certificate number, and say what the instrument is*, and a drafting workflow, an import, a
 * nightly job and a model pipeline all have nothing to put in any of them.
 *
 * ## Several rows per act, on purpose
 *
 * A capital increase in the Gulf routinely meets the registrar, the licensing authority and
 * sometimes the chamber of commerce. One `(authority, date, reference)` triple on the act could not
 * record that, and it is also what makes the ordinary histories recordable: filed, then registered;
 * refused, then re-filed. Each is its own row and all of them stay.
 *
 * ## `requirement` starts at `unknown`
 *
 * Whether an external act was needed at all is a question about the law, and `unknown` is the honest
 * default. `not_required` has to name an approved rule version or a written basis, because the slide
 * §18 describes needs somebody to assert that no registration was necessary — and this makes that
 * assertion impossible to make silently.
 *
 * ## Immutable from birth
 *
 * There is no draft attestation. A mistyped certificate number is **withdrawn with a reason** and a
 * new row recorded; both stay, because §18's "preserve prior company records" applies to the proof
 * as much as to the decision. The only columns a later write may touch are the withdrawal's own.
 */
class LegalGovernanceActRegistration extends Model
{
    use LegalEntityScoped;

    /** Nothing has been filed. The default, and the only outcome that needs no counterpart. */
    public const NOT_FILED = 'not_filed';

    public const FILED = 'filed';

    /** The one outcome that claims the world moved, and the one with four conditions on it. */
    public const REGISTERED = 'registered';

    public const REFUSED = 'refused';

    /** The authority withdrew it — not to be confused with this row being withdrawn. */
    public const WITHDRAWN_BY_AUTHORITY = 'withdrawn';

    /** @var list<string> */
    public const OUTCOMES = [
        self::NOT_FILED, self::FILED, self::REGISTERED, self::REFUSED, self::WITHDRAWN_BY_AUTHORITY,
    ];

    /**
     * What the counterpart issued.
     *
     * Named rather than free text because a reader asking *what have we actually got* is asking
     * which of these, and `receipt` versus `certificate` is the difference between having filed and
     * having been registered.
     *
     * @var list<string>
     */
    public const INSTRUMENTS = [
        'certificate', 'gazette_notice', 'registry_extract', 'stamped_filing', 'licence', 'receipt',
        'letter', 'other',
    ];

    protected $table = 'legal_governance_act_registrations';

    /** @var list<string> */
    protected $fillable = [
        'legal_governance_act_id',
        'legal_entity_id',
        'authority_id',
        // Not every counterpart is an authority this platform holds a row for: a notary, a chamber,
        // a bank.
        'external_party',
        'jurisdiction_id',
        'requirement',
        // Which approved rule said a registration was or was not required. The alternative to a
        // written basis, and the better one: a rule version is citable and dated.
        'requirement_rule_version_id',
        'requirement_basis',
        'outcome',
        'filed_on',
        'registered_on',
        'authority_reference',
        'instrument_kind',
        'evidence_reference',
        'evidence_document_id',
        // The rows the external act produced or changed, where it produced one this platform holds.
        'legal_entity_registration_id',
        'legal_entity_establishment_id',
        'provenance',
        'confidence',
        'verified_by',
        'verified_at',
        'approval_id',
        // The row this one replaces: a corrected transcription, a re-filing after a refusal.
        'supersedes_registration_id',
        'recorded_at',
        'recorded_by',
        'withdrawn_at',
        'withdrawn_by',
        'withdrawal_reason',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'filed_on' => 'immutable_date',
            'registered_on' => 'immutable_date',
            'confidence' => 'string',
            'verified_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    public function act(): BelongsTo
    {
        return $this->belongsTo(LegalGovernanceAct::class, 'legal_governance_act_id');
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    /** The approved rule version that says whether this registration was required. */
    public function requirementRuleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'requirement_rule_version_id');
    }

    /** The registration row the external act produced, where it produced one. */
    public function entityRegistration(): BelongsTo
    {
        return $this->belongsTo(LegalEntityRegistration::class, 'legal_entity_registration_id');
    }

    /** The establishment the external act opened or changed, where it did. */
    public function establishment(): BelongsTo
    {
        return $this->belongsTo(LegalEntityEstablishment::class, 'legal_entity_establishment_id');
    }

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_registration_id');
    }

    /** The later one that took this one's place, for as long as that one has not been taken back. */
    public function replacement(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_registration_id')->whereNull('withdrawn_at');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by')->withTrashed();
    }

    /**
     * Proof that still stands.
     *
     * Both halves, always together. A withdrawn row is a transcription somebody took back, and the
     * two triggers on `legal_entities` read exactly this scope — the defect found in the design's
     * own first draft was that a withdrawal and the act's state were independent and neither read
     * the other, so withdrawing one left the other standing.
     */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('outcome', self::REGISTERED)->whereNull('withdrawn_at');
    }

    public function isStanding(): bool
    {
        return $this->outcome === self::REGISTERED && $this->withdrawn_at === null;
    }
}
