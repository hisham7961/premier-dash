<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recall or a corrective action in the field, as a case this business opened for itself.
 *
 * It records what was decided. It has no column for a notice having been sent, because nothing on this
 * platform sends one.
 */
class ProductRecall extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(ProductAdverseEvent::class, 'product_adverse_event_id');
    }

    public function markets(): HasMany
    {
        return $this->hasMany(ProductRecallMarket::class, 'product_recall_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductRecallBatch::class, 'product_recall_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(ProductRecallEvent::class, 'product_recall_id');
    }

    public function texts(): HasMany
    {
        return $this->hasMany(ProductRecallText::class, 'product_recall_id');
    }
}
