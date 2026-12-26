<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/** What a model answered in a run, until the step it was asked for is written down. */
class WorkforcePaidAnswer extends Model
{
    use KeptInAnOffice;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'run_id' => 'integer', 'answer' => 'array', 'paid_at' => 'immutable_datetime'];
    }
}
