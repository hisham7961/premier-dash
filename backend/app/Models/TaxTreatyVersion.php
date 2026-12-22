<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The text of a treaty over one period, and the rates its articles allow.
 */
class TaxTreatyVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_to' => 'date',
            'verified_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function treaty(): BelongsTo
    {
        return $this->belongsTo(TaxTreaty::class, 'tax_treaty_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(TaxTreatyRate::class, 'tax_treaty_version_id');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    /** Approved, and in force on a day. A draft governs nothing, whatever its dates say. */
    public function scopeGoverningOn(Builder $query, CarbonImmutable $day): Builder
    {
        return $query
            ->whereIn('state', CrossBorderVocabulary::TREATY_GOVERNS)
            ->whereDate('effective_from', '<=', $day->toDateString())
            ->where(static fn (Builder $q): Builder => $q
                ->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day->toDateString()));
    }
}
