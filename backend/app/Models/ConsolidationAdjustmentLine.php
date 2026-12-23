<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One side of one line of a group entry, on an account of the group. */
class ConsolidationAdjustmentLine extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    protected $guarded = ['id'];

    public static function partOf(): string
    {
        return ConsolidationAdjustment::class;
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(ConsolidationAdjustment::class, 'consolidation_adjustment_id');
    }
}
