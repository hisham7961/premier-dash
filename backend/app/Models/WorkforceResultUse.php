<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/** One time a result that was paid for was given again, with its day and what it had cost. */
class WorkforceResultUse extends Model
{
    use KeptInAnOffice;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'kept_result_id' => 'integer', 'deployment_id' => 'integer', 'order_id' => 'integer', 'on_day' => 'immutable_date', 'used_at' => 'immutable_datetime', 'charged_usd' => 'decimal:6', 'estimated_usd' => 'decimal:6'];
    }
}
