<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * That one certificate reaches one product in one market, as somebody read it on the certificate.
 */
class ProductSiteCertificateCoverage extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
        ];
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(ProductSiteCertificate::class, 'product_site_certificate_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProductComplianceProfile::class, 'product_compliance_profile_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
