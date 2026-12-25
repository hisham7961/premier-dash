<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** That one piece of work waits for another of the same office: until it is finished, or for its result as well. */
class WorkforceOrderNeed extends Pivot
{
    use KeptInAnOffice;

    /** @var list<string> */
    public const KINDS = ['finished', 'result'];

    protected $table = 'workforce_order_needs';

    public $incrementing = true;

    protected $guarded = ['id'];
}
