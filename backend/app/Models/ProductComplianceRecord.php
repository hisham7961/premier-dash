<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\RenewedByAnother;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A registration, a health licence or a conformity certificate held against a product-market — §16.
 *
 * Three subjects in one table, told apart by `kind`, because all three are the same shape: a
 * number, an issuing authority, a validity window and a decision. The factory/site certificate of
 * R16.5 is not among them — its subject is a manufacturing facility and one of them covers every
 * product made on that line.
 *
 * ## `legal_entity_id` is denormalised from the profile on purpose
 *
 * `LegalEntityScope` writes `whereIn` against the table it is querying. A child row reached without
 * a join to its parent would be reached without the scope, which is how a child table comes to be
 * the one unscoped door in an otherwise closed module.
 *
 * ## What "in force" means here, and what it deliberately does not
 *
 * {@see self::isInForceOn()} asks only what the record says: approved, inside its window, on the
 * day asked. It does not ask whether the market *requires* this document, because no approved rule
 * in this installation yet states what any real market requires — and answering it from this
 * platform's assumptions would be inventing a legal obligation, which the owner's standing rules
 * forbid outright. `MarketStatusResolver` is where the recorded facts are combined; neither it nor
 * this class invents a requirement.
 */
class ProductComplianceRecord extends Model
{
    use LegalEntityScoped;
    use RenewedByAnother;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'submitted_on' => 'date',
            'decided_on' => 'date',
            'effective_from' => 'date',
            'expires_on' => 'date',
            'recorded_at' => 'datetime',
        ];
    }

    /** Papers an authority decided for, and whose expiry therefore costs something. */
    public function scopeDecidedInFavour(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('status'), array_values(array_filter(
            ProductComplianceVocabulary::RECORD_STATUSES,
            ProductComplianceVocabulary::isDecidedInFavour(...),
        )));
    }

    protected static function forTheSame(): array
    {
        return ['@.product_compliance_profile_id', '@.kind', '@.authority_id', self::plainly('@.standard_reference')];
    }

    protected static function firstDay(): string
    {
        return 'coalesce(@.effective_from, @.decided_on)';
    }

    protected static function lastDay(): string
    {
        return '@.expires_on';
    }

    protected static function holds(): string
    {
        return "@.status = '".ProductComplianceVocabulary::APPROVED."'";
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProductComplianceProfile::class, 'product_compliance_profile_id');
    }

    /** The competent regulator, from the one authority registry — R16.3. Null reads as unknown. */
    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** The composition the authority was shown, where the approval says which one. */
    public function grantedForFormulation(): BelongsTo
    {
        return $this->belongsTo(ProductFormulation::class, 'granted_for_formulation_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /**
     * Whether this document is approved and inside its own validity window on the day asked.
     *
     * The window is half-open at both ends on purpose. A record with no `effective_from` is in
     * force from its decision — several authorities issue an approval with an expiry and no start —
     * and one with no `expires_on` is in force until something says otherwise, which is how an
     * open-ended registration is actually held. Neither null is read as *not in force*: that would
     * make an unrecorded start date into a lapsed registration, and a reader would see
     * `registration_incomplete` for a registration that is perfectly good.
     */
    public function isInForceOn(CarbonImmutable $asOf): bool
    {
        if (! ProductComplianceVocabulary::isDecidedInFavour((string) $this->status)) {
            return false;
        }

        if ($this->effective_from !== null && $asOf->lt(CarbonImmutable::parse((string) $this->effective_from))) {
            return false;
        }

        return $this->expires_on === null
            || $asOf->lte(CarbonImmutable::parse((string) $this->expires_on));
    }

    /** Both sides are recorded and name the same version. */
    public const VERSIONS_AGREE = 'versions_agree';

    /** Both sides are recorded and name different versions: the product was reformulated or relabelled. */
    public const VERSIONS_DIFFER = 'versions_differ';

    /** The product states a version and the approval does not say which one it was granted against. */
    public const VERSION_BINDING_UNKNOWN = 'version_binding_unknown';

    /** Nothing on either side states a version: this installation does not version formulations. */
    public const VERSIONS_NOT_IN_USE = 'versions_not_in_use';

    /**
     * How this record's grant stands against the formulation and label the product carries now.
     *
     * R16.18: *"changing the formulation version moves the status out of approved rather than
     * silently carrying it over."* An authority approves a product as it was composed and labelled
     * on the day it decided, so a reformulation is a new product as far as that approval goes.
     *
     * Four answers rather than a boolean, because collapsing them loses the distinction the
     * requirement turns on, in whichever direction the boolean defaults:
     *
     * - **`versions_differ`** is the failure §16 names, and the only one this platform can state
     *   from recorded facts alone.
     * - **`version_binding_unknown`** is the product carrying version 2 against an approval that
     *   does not say what it covers. Not agreement: a reformulation may well have happened and the
     *   record is silent about whether the authority saw it. §35's *"incomplete evidence is not
     *   confirmed compliance"* decides this one.
     * - **`versions_not_in_use`** is the ordinary state of this table on the day it ships, where
     *   R16.8's versioned formulation record does not exist yet and nothing numbers anything. There
     *   is no reformulation to carry over, so it does not withhold the market status — it is
     *   published beside it instead, so a reader can see that the binding the requirement asks for
     *   is not being kept.
     *
     * A boolean defaulting to false would make every honest registration in an installation that
     * does not version formulations read as incomplete; one defaulting to true would make an
     * approval granted against a formulation nobody recorded read as covering the current one.
     * Neither is a thing to choose between.
     */
    public function versionBindingAgainst(ProductComplianceProfile $profile): string
    {
        $pairs = [
            [$profile->formulation_version, $this->granted_for_formulation_version],
            [$profile->label_version, $this->granted_for_label_version],
        ];

        $stated = false;

        // Checked in two passes, worst finding first: a product whose formulation differs and
        // whose label binding is merely unrecorded is a reformulation, and reporting the label's
        // silence would send a reader to the smaller of the two problems.
        foreach ($pairs as [$current, $granted]) {
            if ($current !== null && $granted !== null && (int) $current !== (int) $granted) {
                return self::VERSIONS_DIFFER;
            }
        }

        foreach ($pairs as [$current, $granted]) {
            if ($current === null && $granted === null) {
                continue;
            }

            $stated = true;

            if ($current === null || $granted === null) {
                return self::VERSION_BINDING_UNKNOWN;
            }
        }

        return $stated ? self::VERSIONS_AGREE : self::VERSIONS_NOT_IN_USE;
    }
}
