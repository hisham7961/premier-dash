<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * One year of a jurisdiction's official holidays, and whether the list is known to be the whole of it.
 */
class LegalHolidayYear extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'is_complete' => 'boolean'];
    }

    /**
     * Whether the lists of a year in a place and everything above it hold every holiday of it, or null
     * where nobody recorded one. A list that is known not to be whole leaves the year open, whichever of
     * them it is. A place with no list of its own does not.
     *
     * @param  Collection<int, self>  $lists
     */
    public static function areWhole(Collection $lists): ?bool
    {
        return $lists->isEmpty() ? null : ! $lists->contains('is_complete', false);
    }

    /**
     * The places whose list keeps a year open.
     *
     * @param  Collection<int, self>  $lists
     * @return list<array{id: int, name: string, name_ar: string}>
     */
    public static function notWhole(Collection $lists): array
    {
        return $lists->where('is_complete', false)->values()->map(static fn (self $list): array => [
            'id' => (int) $list->jurisdiction_id, 'name' => (string) $list->jurisdiction?->name, 'name_ar' => (string) $list->jurisdiction?->name_ar,
        ])->all();
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(LegalHoliday::class)->orderBy('observed_on');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
