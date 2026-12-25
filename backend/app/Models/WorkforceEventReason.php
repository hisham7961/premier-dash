<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/**
 * Why something was done to an employee, as whoever did it wrote it, beside the event of that number in the office.
 * Written by `StaffDesk` in the transaction of the act, and kept as it was written.
 */
class WorkforceEventReason extends Model
{
    use KeptInAnOffice;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'office_id' => 'integer', 'seq' => 'integer', 'deployment_id' => 'integer'];
    }
}
