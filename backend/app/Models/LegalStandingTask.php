<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\WaitsForItsTurn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A piece of legal work that comes round again: how often, for whom, and who does it.
 *
 * It holds an instruction and never an authority. Each turn asks again whether the person who set it
 * may still give out this work and whether the person who gets it can still open it.
 */
class LegalStandingTask extends Model
{
    use LegalEntityScoped;
    use WaitsForItsTurn;

    public const OPENED = 'opened';

    /** The last turn's task is not finished, so no second one was put beside it. */
    public const STILL_OPEN = 'still_open';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    /** @var list<string> */
    public const OUTCOMES = [self::OPENED, self::STILL_OPEN, self::REFUSED, self::FAILED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hour' => 'integer',
            'weekday' => 'integer',
            'day_of_month' => 'integer',
            'month' => 'integer',
            'days_to_do_it' => 'integer',
            'enabled' => 'boolean',
            'last_fired_at' => 'immutable_datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function lastTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'last_task_id');
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }
}
