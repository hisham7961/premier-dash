<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where one account of one company goes among the group's accounts. */
class ConsolidationMapping extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    protected $guarded = ['id'];

    public static function partOf(): string
    {
        return ConsolidationChart::class;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ConsolidationAccount::class, 'consolidation_account_id');
    }
}
