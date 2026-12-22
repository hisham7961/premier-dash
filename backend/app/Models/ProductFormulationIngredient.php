<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ingredient of one version, with its share where somebody recorded it.
 */
class ProductFormulationIngredient extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'percentage' => 'decimal:6',
        ];
    }

    public function formulation(): BelongsTo
    {
        return $this->belongsTo(ProductFormulation::class, 'product_formulation_id');
    }
}
