<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One document of a product's safety file, who reviewed it, when, and when it is due again.
 */
class ProductSafetyDocument extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reviewed_on' => 'date',
            'review_due_on' => 'date',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProductComplianceProfile::class, 'product_compliance_profile_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }
}
