<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** How one guardian watches one company, and when it last looked. */
class StrategyGuardian extends Model
{
    use LegalEntityScoped;

    protected $attributes = ['limits' => '{}', 'left_out' => '[]', 'told_to' => '[]', 'heard' => '{}', 'struggles' => '{}'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'limits' => 'array', 'left_out' => 'array', 'told_to' => 'array', 'heard' => 'array', 'struggles' => 'array', 'hour' => 'integer', 'weekday' => 'integer', 'month_day' => 'integer', 'look_back_days' => 'integer', 'horizon_days' => 'integer', 'rest_hours' => 'integer', 'quiet_days' => 'integer', 'priority' => 'integer', 'minutes_a_day' => 'integer', 'tasks_a_day' => 'integer', 'version' => 'integer', 'hears_changes' => 'boolean', 'opens_tasks' => 'boolean', 'on_since' => 'immutable_datetime', 'looked_at' => 'immutable_datetime', 'heard_since' => 'immutable_datetime', 'heard_last' => 'immutable_datetime', 'asked_at' => 'immutable_datetime'];
    }

    /** @return HasMany<StrategyGuardRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(StrategyGuardRun::class, 'guardian_id');
    }

    /** @return HasMany<StrategyGuardianVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(StrategyGuardianVersion::class, 'guardian_id');
    }

    /** @return HasMany<StrategyGuardianProposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(StrategyGuardianProposal::class, 'guardian_id');
    }
}
