<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One fact as it stood on a page, with the words it was read from, how it was read and what speaks against it. */
class ResearchObservation extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'doubts' => 'array', 'happened_on' => 'immutable_date', 'valid_until' => 'immutable_date',
            'published_on' => 'immutable_date', 'observed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ResearchPageVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ResearchPageVersion::class, 'research_page_version_id');
    }

    /** @return HasMany<ResearchTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ResearchTranslation::class)->orderBy('language');
    }
}
