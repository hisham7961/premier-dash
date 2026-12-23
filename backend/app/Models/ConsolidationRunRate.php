<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;

/** One rate a run used, or the first day there was none. */
class ConsolidationRunRate extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['missing_on' => 'immutable_date', 'given_on' => 'immutable_date'];
    }

    public static function partOf(): string
    {
        return ConsolidationRun::class;
    }
}
