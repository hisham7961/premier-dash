<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A batch one recall reaches, as printed on the pack, and the mirrored lot where there is one.
 */
class ProductRecallBatch extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function recall(): BelongsTo
    {
        return $this->belongsTo(ProductRecall::class, 'product_recall_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(InventoryLot::class, 'inventory_lot_id');
    }
}
