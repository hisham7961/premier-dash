<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One party holding one role for one product in one market, from a date to a date.
 */
class ProductMarketParty extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProductComplianceProfile::class, 'product_compliance_profile_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(ProductParty::class, 'product_party_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(ProductSite::class, 'product_site_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function isInForceOn(CarbonImmutable $asOf): bool
    {
        return ($this->effective_from === null || $asOf->gte(CarbonImmutable::parse((string) $this->effective_from)))
            && ($this->effective_to === null || $asOf->lte(CarbonImmutable::parse((string) $this->effective_to)));
    }
}
