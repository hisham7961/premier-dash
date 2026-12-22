<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A market one recall reaches.
 */
class ProductRecallMarket extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function recall(): BelongsTo
    {
        return $this->belongsTo(ProductRecall::class, 'product_recall_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }
}
