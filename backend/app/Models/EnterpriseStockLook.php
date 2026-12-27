<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody looked at what the store counts and the books say of an article, and wrote down what it was. Nothing in either is changed by it. */
class EnterpriseStockLook extends Model
{
    use LegalEntityScoped;

    public const FOUND = ['counted_wrong', 'booked_late', 'broken', 'gone', 'other_place', 'other'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['fabric_entity_id' => 'integer', 'counted_on' => 'immutable_date', 'looked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function lookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'looked_by')->withTrashed();
    }

    /** @return BelongsTo<FabricEntity, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(FabricEntity::class, 'fabric_entity_id');
    }
}
