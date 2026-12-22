<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Scopes\PrivilegeScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What was actually done about an obligation, and what proves it.
 *
 * A row here is a claim until a person accepts it. Only an accepted one lets the trigger
 * `legal_obligations_compliant_has_evidence` pass, and only while it still stands: it can expire,
 * its file can change, and the rule it was accepted against can be replaced. `EvidenceStanding`
 * answers which. Once decided a row is not edited; a correction is a new version with its own
 * decision, and the database holds both rules.
 *
 * `kind` is a closed list. The kinds point at different systems — a receipt number at an authority,
 * a path at the document store, a reference at the mirror — which is why `reference` is a string
 * rather than a polymorphic pair: a `*_type`/`*_id` column pair would claim they are all rows in
 * this database.
 *
 * `legal_entity_id` is denormalised so `LegalEntityScope` reaches this table directly rather than
 * through a join a caller can forget. A two-column foreign key onto
 * `legal_obligations (id, legal_entity_id)` is what makes that safe: the column cannot name a
 * different entity from the obligation it belongs to.
 */
class LegalObligationEvidence extends Model
{
    use LegalEntityScoped;

    protected $table = 'legal_obligation_evidence';

    /** A receipt from the authority — the strongest of the six, because somebody else issued it. */
    public const FILING_RECEIPT = 'filing_receipt';

    public const DOCUMENT = 'document';

    /** The text of the law itself, cited at an exact version. */
    public const SOURCE_VERSION = 'source_version';

    public const TRANSACTION = 'transaction';

    /** Somebody's statement that it was done. The weakest, and still better than nothing recorded. */
    public const ATTESTATION = 'attestation';

    public const EXTERNAL_REFERENCE = 'external_reference';

    /** @var list<string> */
    public const KINDS = [
        self::FILING_RECEIPT, self::DOCUMENT, self::SOURCE_VERSION,
        self::TRANSACTION, self::ATTESTATION, self::EXTERNAL_REFERENCE,
    ];

    /** Seen by this platform or its owner first hand. */
    public const OBSERVED = 'observed';

    /** Stated by the person who recorded it. */
    public const ASSERTED = 'asserted';

    /** Read out of a document by a model. A person still has to accept it. */
    public const AI_EXTRACTED = 'ai_extracted';

    /** Checked against its origin by a named person. */
    public const VERIFIED = 'verified';

    /** @var list<string> */
    public const PROVENANCES = [self::OBSERVED, self::ASSERTED, self::AI_EXTRACTED, self::VERIFIED];

    /** It shows the duty was met. */
    public const FULFILMENT = 'fulfilment';

    /** It shows the duty was not met: a penalty notice, a rejected return. */
    public const FAILURE = 'failure';

    /** @var list<string> */
    public const SHOWS = [self::FULFILMENT, self::FAILURE];

    public const AWAITING = 'awaiting';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    /** A later version of it was accepted. */
    public const REPLACED = 'replaced';

    /** Accepted once, and taken back with a reason. */
    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const REVIEW_STATES = [
        self::AWAITING, self::ACCEPTED, self::REJECTED, self::REPLACED, self::WITHDRAWN,
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'recorded_at' => 'datetime',
            'valid_until' => 'date',
            'reviewed_at' => 'immutable_datetime',
            'version' => 'integer',
            'legal_hold' => 'boolean',
            'legal_hold_at' => 'immutable_datetime',
        ];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'legal_hold_by')->withTrashed();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /**
     * The same paper, to be weighed and not shown: its file, and nothing that names it.
     *
     * What a duty's status rests on does not depend on who is looking, so a privileged paper is weighed
     * like any other. Seen through {@see document()}, it would read as a file that is gone.
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id')
            ->withoutGlobalScope(PrivilegeScope::class)
            ->select(['id', 'legal_entity_id', 'ai_attachment_id', 'bytes_discarded_at']);
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function acceptedRuleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'accepted_rule_version_id');
    }

    /** The version this one corrects. */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    /** Whether the person who recorded it is also the one who accepted it. A reader should know. */
    public function wasAcceptedByItsRecorder(): bool
    {
        return $this->review_state === self::ACCEPTED
            && $this->reviewed_by !== null
            && (int) $this->reviewed_by === (int) $this->recorded_by;
    }

    /**
     * Whether this came from outside this platform.
     *
     * Worth asking: an attestation is somebody here saying it was done, and a receipt is an
     * authority saying so. Both are evidence and they are not the same weight, exactly as §7 keeps
     * a consultant's note apart from an authority's publication.
     */
    public function isIndependent(): bool
    {
        return in_array($this->kind, [self::FILING_RECEIPT, self::SOURCE_VERSION, self::EXTERNAL_REFERENCE], true);
    }
}
