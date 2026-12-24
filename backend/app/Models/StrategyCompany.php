<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whether the strategic center is on for one company, since when and by whom. Read and written by `StrategySwitch`. */
class StrategyCompany extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'is_paused' => 'boolean', 'turned_at' => 'immutable_datetime', 'paused_at' => 'immutable_datetime', 'paused_until' => 'immutable_datetime', 'is_stopped' => 'boolean', 'pause_before_the_stop' => 'array'];
    }

    /** Nothing is done unasked for. A pause that has a day ends with it, whether or not anybody took it off. */
    public function rests(): bool
    {
        return $this->is_paused && ($this->paused_until === null || $this->paused_until->isFuture());
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function turnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'turned_by')->withTrashed();
    }

    public function pausedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paused_by')->withTrashed();
    }
}
