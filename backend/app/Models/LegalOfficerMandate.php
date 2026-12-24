<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\WaitsForItsTurn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Leave for the legal officer to work on one legal person's file by itself, and who gave it.
 *
 * It holds an instruction and no authority. What a run may read and make is whatever the person who
 * gave it may read and make at that moment, so leave outlives the right it was given on by nothing.
 */
class LegalOfficerMandate extends Model
{
    use LegalEntityScoped;
    use WaitsForItsTurn;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'operations' => 'array',
            'hour' => 'integer',
            'weekday' => 'integer',
            'enabled' => 'boolean',
            'granted_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'last_run_at' => 'immutable_datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by')->withTrashed();
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }

    public function runs(): HasMany
    {
        return $this->hasMany(LegalOfficerRun::class);
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }
}
