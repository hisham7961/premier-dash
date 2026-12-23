<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;

/** One account of the group. Its class decides where it stands and which rate its figures take. */
class ConsolidationAccount extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    public const ASSET = 'asset';

    public const LIABILITY = 'liability';

    public const EQUITY = 'equity';

    public const INCOME = 'income';

    public const COST_OF_SALES = 'cost_of_sales';

    public const EXPENSE = 'expense';

    public const CLASSES = [self::ASSET, self::LIABILITY, self::EQUITY, self::INCOME, self::COST_OF_SALES, self::EXPENSE];

    /** What is owned and owed, at one day. */
    public const BALANCES = [self::ASSET, self::LIABILITY];

    /** What was earned and spent, over a period. */
    public const FLOWS = [self::INCOME, self::COST_OF_SALES, self::EXPENSE];

    protected $guarded = ['id'];

    public static function partOf(): string
    {
        return ConsolidationChart::class;
    }
}
