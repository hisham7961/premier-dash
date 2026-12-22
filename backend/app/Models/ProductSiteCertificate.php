<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a site was certified against, by whom, under what number and until when.
 */
class ProductSiteCertificate extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'expires_on' => 'date',
            'withdrawn_on' => 'date',
        ];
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
