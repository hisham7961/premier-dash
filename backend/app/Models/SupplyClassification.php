<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DatedStatement;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a product is in law when it is supplied: goods, a service, or something delivered online.
 *
 * Beside the mirrored product and never on it. The books' own type is a setting somebody chose for
 * stock-keeping and cannot tell a download from a visit.
 */
class SupplyClassification extends Model
{
    use DatedStatement;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function oneStandsFor(): array
    {
        return ['product_id'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<LegalDocument, $this> the paper behind it, absent for whoever may not be told of it */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }
}
