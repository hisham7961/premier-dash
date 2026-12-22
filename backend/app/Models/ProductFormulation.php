<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One composition of one product. A change is the next version, so this row is never edited.
 */
class ProductFormulation extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function ingredients(): HasMany
    {
        return $this->hasMany(ProductFormulationIngredient::class, 'product_formulation_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
