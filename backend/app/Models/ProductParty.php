<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A manufacturer, an importer, a distributor or an authorised representative, once.
 *
 * The role is not here. It belongs to a product's file in a market, because the same party imports in
 * one country and only distributes in another, and a role on this row would need a second row saying
 * the same name to express that.
 */
class ProductParty extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** The same party in the mirror, where the books know it. */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function sites(): HasMany
    {
        return $this->hasMany(ProductSite::class, 'product_party_id');
    }
}
