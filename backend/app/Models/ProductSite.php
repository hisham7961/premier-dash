<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place where something is made. Certificates hang here, not on the products made there.
 */
class ProductSite extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    /** Who operates it. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(ProductParty::class, 'product_party_id');
    }

    /** The entity's own premises, where this is one of them. */
    public function establishment(): BelongsTo
    {
        return $this->belongsTo(LegalEntityEstablishment::class, 'legal_entity_establishment_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(ProductSiteCertificate::class, 'product_site_id');
    }
}
