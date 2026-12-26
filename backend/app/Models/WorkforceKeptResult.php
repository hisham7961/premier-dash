<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/** A result that cost something and holds for a while, so that the same question in the same office is not paid for twice. */
class WorkforceKeptResult extends Model
{
    use KeptInAnOffice;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'skill_version' => 'integer', 'result' => 'array', 'rests_on' => 'array', 'used_again' => 'integer', 'charged_usd' => 'decimal:6', 'estimated_usd' => 'decimal:6', 'run_id' => 'integer', 'up_to_entry' => 'integer', 'made_at' => 'immutable_datetime', 'good_until' => 'immutable_datetime'];
    }
}
