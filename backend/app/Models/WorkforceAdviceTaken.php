<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;

/** What a person carried out about an advice on the staff, with what the advice rested on that day. Written by `Quality\AdviceTaken`, never changed. */
class WorkforceAdviceTaken extends Model
{
    use KeptInAnOffice;

    public $timestamps = false;

    protected $table = 'workforce_advice_taken';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['because' => 'array', 'office_id' => 'integer', 'deployment_id' => 'integer', 'with_id' => 'integer', 'done_to_id' => 'integer', 'count' => 'integer', 'event_seq' => 'integer', 'by_user_id' => 'integer',
            'advised_at' => 'immutable_datetime', 'at' => 'immutable_datetime'];
    }
}
