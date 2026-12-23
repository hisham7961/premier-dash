<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One product's compliance file in one market, for one legal person in one commercial role — §16.
 *
 * ## The only model in this codebase carrying both scopes, and why
 *
 * Every other private V4 table uses `LegalEntityScoped` alone, because §29 makes the legal entity
 * the canonical scope of a legal record and nothing is shared between legal entities. This row is
 * the first that is also *about a mirrored Odoo record*, and §16 adds a requirement §29 does not:
 * *"strict company and connection isolation everywhere, including group mode, standalone companies
 * and planned companies"*, with its own acceptance asking that a profile of company A be invisible
 * to a reader holding only company B.
 *
 * Both scopes are `whereIn` and both fail closed, so applying both is their intersection: a reader
 * sees the files of the legal entities they hold, in the companies they hold. Written as two traits
 * rather than as a hand-rolled company check in the registry, because a check that lives in a
 * service is a check some later reader of the model does not know to make.
 *
 * It does **not** inherit the product's scope and must not. `Product::companyColumnIsNullable()` is
 * true — one Odoo account shares a product between its companies — so a profile scoped by the
 * product's `company_id` would be scoped by a column that is null for most products: matched by no
 * `whereIn` and belonging to nobody.
 *
 * ## It holds no status
 *
 * The market status is derived by `App\Domain\Legal\Products\MarketStatusResolver` on every read
 * and never stored. A validity window lapses by the clock rather than by an update, so a stored
 * status would be read as current on the morning after a registration expired.
 */
class ProductComplianceProfile extends Model
{
    // Two statements, not one: `LegalEntityIsolationTest::every_scoped_model_is_in_this_data_set`
    // greps the model files for the literal `use LegalEntityScoped;`, and a model that hid the
    // trait inside a combined statement would slip past the one test that proves it fails closed.
    use CompanyScoped;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'researched_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The mirrored product. Read-only: nothing in §16 writes to Odoo or to its mirror. */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    /** How this market classes the product, one row for each scheme and each stretch of days. */
    public function classifications(): HasMany
    {
        return $this->hasMany(ProductClassification::class, 'product_compliance_profile_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(ProductComplianceRecord::class, 'product_compliance_profile_id');
    }

    /** The composition the product has now, as this market's file knows it. */
    public function formulation(): BelongsTo
    {
        return $this->belongsTo(ProductFormulation::class, 'product_formulation_id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(ProductMarketParty::class, 'product_compliance_profile_id');
    }

    public function labels(): HasMany
    {
        return $this->hasMany(ProductLabel::class, 'product_compliance_profile_id');
    }

    public function claimVerdicts(): HasMany
    {
        return $this->hasMany(ProductClaimVerdict::class, 'product_compliance_profile_id');
    }

    public function safetyDocuments(): HasMany
    {
        return $this->hasMany(ProductSafetyDocument::class, 'product_compliance_profile_id');
    }

    public function importRestrictions(): HasMany
    {
        return $this->hasMany(ProductImportRestriction::class, 'product_compliance_profile_id');
    }

    /** The site certificates somebody read as reaching this product in this market. */
    public function siteCertificateCoverages(): HasMany
    {
        return $this->hasMany(ProductSiteCertificateCoverage::class, 'product_compliance_profile_id');
    }

    /**
     * Which product and where, for a list that has other things in it. A product Odoo no longer has
     * is told by its market alone.
     *
     * @return array{en: string, ar: string}
     */
    public function called(): array
    {
        $product = (string) $this->product?->name;
        $in = static fn (?string $market): string => $product === '' ? (string) $market : $product.' ('.$market.')';

        return ['en' => $in($this->jurisdiction?->name), 'ar' => $in($this->jurisdiction?->name_ar ?? $this->jurisdiction?->name)];
    }

    /**
     * Whether anybody has established what this market requires.
     *
     * Asked of the row rather than compared inline, because §35's *"an unresearched product-market
     * must read as unresearched, never as compliant"* is the rule most easily lost to a `!== null`
     * somewhere: a profile row exists as soon as somebody opens the screen, and its existence is
     * not a finding about the market.
     */
    public function hasBeenResearched(): bool
    {
        return $this->research_state !== ProductComplianceVocabulary::NOT_RESEARCHED;
    }
}
