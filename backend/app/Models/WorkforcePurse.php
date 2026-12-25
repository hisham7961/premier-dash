<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What one run may take and what it took besides money: pages, searches and time. What it paid stands in `ai_spend`,
 * under the number of the purse. A run that is taken up again after a break goes on with the same one.
 */
class WorkforcePurse extends Model
{
    use KeptInAnOffice;

    /** One that was not heard of for so long is not counted as being at work. */
    public const SILENT_AFTER_MINUTES = 15;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'run_id' => 'integer', 'order_id' => 'integer', 'deployment_id' => 'integer', 'department_id' => 'integer', 'project_id' => 'integer', 'user_id' => 'integer',
            'most' => 'array', 'projects' => 'array', 'pages' => 'integer', 'searches' => 'integer', 'seconds' => 'integer', 'opened_times' => 'integer',
            'opened_at' => 'immutable_datetime', 'heard_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    /** The time it was open, all in all. */
    public function secondsUntil(CarbonImmutable $now): int
    {
        return $this->seconds + ($this->closed_at === null ? max(0, (int) $this->opened_at->diffInSeconds($now)) : 0);
    }
}
