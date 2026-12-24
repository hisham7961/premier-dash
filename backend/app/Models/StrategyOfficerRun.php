<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One day of the officer of a company. */
class StrategyOfficerRun extends Model
{
    use LegalEntityScoped;

    public const OPEN = 'open';

    public const ENDED = 'ended';

    public const STOPPED = 'stopped';

    public const STATES = [self::OPEN, self::ENDED, self::STOPPED];

    protected $guarded = ['id'];

    protected $attributes = ['takes' => 0, 'seconds' => 0];

    protected function casts(): array
    {
        return ['on_day' => 'immutable_date', 'ended_at' => 'immutable_datetime', 'takes' => 'integer', 'seconds' => 'integer'];
    }

    /** @return HasMany<StrategyOfficerStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(StrategyOfficerStep::class, 'run_id');
    }

    /** @return BelongsTo<StrategyOfficerMandate, $this> */
    public function mandate(): BelongsTo
    {
        return $this->belongsTo(StrategyOfficerMandate::class, 'mandate_id');
    }

    /** @return BelongsTo<User, $this> */
    public function stoppedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by')->withTrashed();
    }
}
