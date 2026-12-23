<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;

/**
 * Two mirrored companies that look like one business, and what a person said about them: that they
 * are one, and which of the two counts, or that they are two. The lower number is always first.
 */
class ConsolidationPairRuling extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    public const SAME = 'same';

    public const DIFFERENT = 'different';

    public const VERDICTS = [self::SAME, self::DIFFERENT];

    protected $guarded = ['id'];

    public static function partOf(): string
    {
        return ConsolidationStructure::class;
    }
}
