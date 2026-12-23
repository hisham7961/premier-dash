<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;

/**
 * One part of one line: an account of a company, one side of a verified dealing, or a line of a group
 * entry, with the amount it had, the rate and the share it was taken in at, and what came of it.
 */
class ConsolidationRunPart extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    public const COMPANIES = 'companies';

    public const ELIMINATIONS = 'eliminations';

    public const ADJUSTMENTS = 'adjustments';

    public const SIDES = [self::COMPANIES, self::ELIMINATIONS, self::ADJUSTMENTS];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['missing' => 'array', 'steps' => 'array', 'counted_from' => 'immutable_date', 'counted_to' => 'immutable_date'];
    }

    public static function partOf(): string
    {
        return ConsolidationRun::class;
    }
}
