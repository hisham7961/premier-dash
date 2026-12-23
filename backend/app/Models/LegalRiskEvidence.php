<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a legal risk rests on — V4 §21's R21.6.
 *
 * Each item carries its hash and where it came from, which is what makes an evidence set checkable
 * a year later: a closure recorded against a digest can be re-verified against the documents still
 * attached, and a document quietly replaced stops matching.
 *
 * `affects` names the figures it bears on, each by its word in `AffectedFigure`: what was sold, the
 * tax on it, what a return declared. A list of names and not of keys, because the figures live in
 * different tables and some of them are only worked out when they are read.
 *
 * `legal_entity_id` is denormalised so `LegalEntityScope` reaches this table directly, and the
 * two-column foreign key onto `legal_risks (id, legal_entity_id)` is what makes that safe.
 */
class LegalRiskEvidence extends Model
{
    use LegalEntityScoped;

    protected $table = 'legal_risk_evidence';

    /** A document somebody attached. */
    public const DOCUMENT = 'document';

    /** A record in the mirror — an invoice, a payment, a journal entry. */
    public const TRANSACTION = 'transaction';

    /** A receipt from an authority. The strongest, because somebody else issued it. */
    public const FILING_RECEIPT = 'filing_receipt';

    /** A letter, an email, a notice. */
    public const CORRESPONDENCE = 'correspondence';

    /** This platform's own working, shown rather than asserted. */
    public const CALCULATION = 'calculation';

    public const EXTERNAL_REFERENCE = 'external_reference';

    /** @var list<string> */
    public const KINDS = [
        self::DOCUMENT, self::TRANSACTION, self::FILING_RECEIPT,
        self::CORRESPONDENCE, self::CALCULATION, self::EXTERNAL_REFERENCE,
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'affects' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class, 'legal_risk_id');
    }

    /** The paper of the archive it is, where it was chosen from there. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /**
     * Whether this came from outside this platform.
     *
     * Worth asking for the reason the obligation's evidence asks it: a receipt from an authority
     * and this platform's own calculation are both evidence and are not the same weight.
     */
    public function isIndependent(): bool
    {
        return in_array($this->kind, [self::FILING_RECEIPT, self::CORRESPONDENCE, self::EXTERNAL_REFERENCE], true);
    }
}
