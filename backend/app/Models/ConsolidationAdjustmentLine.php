<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One side of one line of a group entry, on an account of the group.
 *
 * It keeps what that account was called and which class it was of, because its code outlives the
 * version of the accounts it was taken from.
 */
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

    /** Whether this is the account the line was approved for. One of the same code that is called otherwise, or is of another class, is another account. */
    public function isOn(?ConsolidationAccount $account): bool
    {
        return $account !== null
            && [$this->account_code, $this->account_class, $this->account_name, $this->account_name_ar] === [$account->code, $account->class, $account->name, $account->name_ar];
    }
}
