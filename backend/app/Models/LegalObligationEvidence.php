<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What was actually done about an obligation, and what proves it.
 *
 * §9 asks for "evidence ... filing receipts", and §9's compliant status costs one of these: the
 * trigger `legal_obligations_compliant_has_evidence` counts rows here before letting an obligation
 * read `compliant`. The ordering that follows is deliberate — evidence is recorded first and the
 * status moves second — because a row that could be marked compliant and have its evidence attached
 * afterwards was compliant, briefly, on nothing.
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

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'recorded_at' => 'datetime',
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
        return $this->belongsTo(User::class, 'recorded_by');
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
