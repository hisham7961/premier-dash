<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What a version plans for one month, quarter or year, and how many pieces are meant to be behind it where it says so. */
class BudgetVersionPeriod extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_start' => 'immutable_date:Y-m-d', 'period_end' => 'immutable_date:Y-m-d', 'amount' => 'decimal:6', 'pieces' => 'decimal:6'];
    }
}
