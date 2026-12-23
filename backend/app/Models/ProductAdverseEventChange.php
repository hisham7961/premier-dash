<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One correction of a report of harm: which particulars it changed, from what to what, and why.
 *
 * The person is never among the particulars, and the reason can speak of them, so it is encrypted and
 * hidden like everything else that does. Rows are only added.
 *
 * @property int $id
 * @property int $product_adverse_event_id
 * @property array<string, array{from: mixed, to: mixed}> $changes
 * @property string $reason
 */
class ProductAdverseEventChange extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['reason'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'reason' => 'encrypted', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<ProductAdverseEvent, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(ProductAdverseEvent::class, 'product_adverse_event_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
