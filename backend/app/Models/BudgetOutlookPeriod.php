<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One period of an outlook: what happened, what was worked out ahead with its range, or what a person wrote. */
class BudgetOutlookPeriod extends Model
{
    use LegalEntityScoped;

    public const ACTUAL = 'actual';

    public const FORECAST = 'forecast';

    public const BY_HAND = 'by_hand';

    public const UNKNOWN = 'unknown';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => 'immutable_date:Y-m-d', 'period_end' => 'immutable_date:Y-m-d', 'amount' => 'decimal:6', 'low' => 'decimal:6', 'high' => 'decimal:6', 'is_estimate' => 'boolean'];
    }
}
