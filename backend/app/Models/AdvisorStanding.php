<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an adviser is licensed or admitted to do, where, and between which days.
 *
 * Recorded by somebody here who says what they were shown. No professional register was asked, so
 * nothing that reads this may call it verified.
 */
class AdvisorStanding extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'valid_from' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'attested_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function attestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attested_by')->withTrashed();
    }

    /** Those that hold on a day, both ends included. */
    public function scopeCurrentOn(Builder $query, string $day): Builder
    {
        return $query->whereNull('withdrawn_at')
            ->where('valid_from', '<=', $day)
            ->where(static fn (Builder $until): Builder => $until->whereNull('valid_until')->orWhere('valid_until', '>=', $day));
    }

    public function stateOn(string $day): string
    {
        return match (true) {
            $this->withdrawn_at !== null => 'withdrawn',
            $this->valid_from->toDateString() > $day => 'not_begun',
            $this->valid_until !== null && $this->valid_until->toDateString() < $day => 'ended',
            default => 'current',
        };
    }
}
