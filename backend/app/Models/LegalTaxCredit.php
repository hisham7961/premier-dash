<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\TaxLedgerEntry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Something this business claims against a tax — V4 §10, R10.16.
 *
 * A credit reduces the tax and not the base, so it is never netted into a computed figure: the
 * liability before it, the credit applied and the liability after are three figures.
 *
 * ## Two independent questions, and a credit has to answer both
 *
 * *Has somebody approved putting this on the register?* is `status`. *Is the business entitled to
 * it?* is `eligibility`, and `uncertain` is a complete answer to it — the entitlement is disputed
 * or unread, and until somebody settles it the credit reduces nothing. A reader is told it exists
 * and that it was left out, because a relief dropped in silence is as wrong as one taken early.
 *
 * Changing the answer is a revision like any other. The eligibility is signed with the amount, so
 * a credit approved as uncertain cannot become eligible under the same approval.
 *
 * ## The evidence is pointed at and not copied
 *
 * `evidence_kind` and `evidence_reference` say what proves the claim and where somebody can find
 * it. The document itself is usually an authority's letter, and it stays where it is.
 */
class LegalTaxCredit extends Model
{
    use HasFactory;
    use LegalEntityScoped;
    use TaxLedgerEntry;

    /** Entitled, and the basis says why. The only credits that reduce a figure. */
    public const ELIGIBLE = 'eligible';

    /** Nobody has settled it. Reduces nothing, and is listed for somebody to review. */
    public const UNCERTAIN = 'uncertain';

    /** Settled, and the answer was no. Kept, so the question is not asked again from nothing. */
    public const INELIGIBLE = 'ineligible';

    /** @var list<string> */
    public const ELIGIBILITIES = [self::ELIGIBLE, self::UNCERTAIN, self::INELIGIBLE];

    protected $fillable = [
        'legal_entity_id',
        'jurisdiction_id',
        'tax_type',
        'period_from',
        'period_to',
        'amount',
        'currency_code',
        'eligibility',
        'eligibility_basis',
        'eligibility_basis_ar',
        'evidence_kind',
        'evidence_reference',
        'status',
        'content_digest',
        'proposed_by',
        'proposed_at',
        'decided_by',
        'decided_at',
        'decision_note',
        'supersedes_id',
        'superseded_by_id',
    ];

    public static function figureColumn(): string
    {
        return 'amount';
    }

    public static function claimColumns(): array
    {
        return [
            'eligibility',
            'eligibility_basis',
            'eligibility_basis_ar',
            'evidence_kind',
            'evidence_reference',
        ];
    }
}
