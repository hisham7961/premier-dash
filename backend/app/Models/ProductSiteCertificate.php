<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\RenewedByAnother;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as Statement;

/**
 * What a site was certified against, by whom, under what number and until when.
 */
class ProductSiteCertificate extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;
    use RenewedByAnother;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'expires_on' => 'date',
            'withdrawn_on' => 'date',
        ];
    }

    /** Whoever issues the next one may be somebody else. */
    protected static function forTheSame(): array
    {
        return ['@.product_site_id', '@.kind', self::plainly('@.standard_reference')];
    }

    protected static function firstDay(): string
    {
        return '@.issued_on';
    }

    protected static function lastDay(): string
    {
        return '@.expires_on';
    }

    protected static function holds(): string
    {
        return '@.withdrawn_on is null';
    }

    /** One nobody has read against a market the old one reached leaves that market without. */
    protected static function takesOver(Statement $renewal): void
    {
        $renewal->whereNotExists(static fn (Statement $market): Statement => $market->selectRaw('1')
            ->from('product_site_certificate_coverages as reached')
            ->whereColumn('reached.product_site_certificate_id', 'product_site_certificates.id')
            ->whereNotExists(static fn (Statement $still): Statement => $still->selectRaw('1')
                ->from('product_site_certificate_coverages as kept')
                ->whereColumn('kept.legal_entity_id', 'reached.legal_entity_id')
                ->whereColumn('kept.product_compliance_profile_id', 'reached.product_compliance_profile_id')
                ->whereColumn('kept.product_site_certificate_id', 'renewal.id')));
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ProductSite::class, 'product_site_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /** The product files a person read this certificate as covering. */
    public function coverages(): HasMany
    {
        return $this->hasMany(ProductSiteCertificateCoverage::class, 'product_site_certificate_id');
    }

    /** Issued, not withdrawn and inside its dates. A certificate with no expiry is held until one is recorded. */
    public function isInForceOn(CarbonImmutable $asOf): bool
    {
        if ($this->withdrawn_on !== null && $asOf->gte(CarbonImmutable::parse((string) $this->withdrawn_on))) {
            return false;
        }

        return ($this->issued_on === null || $asOf->gte(CarbonImmutable::parse((string) $this->issued_on)))
            && ($this->expires_on === null || $asOf->lte(CarbonImmutable::parse((string) $this->expires_on)));
    }
}
