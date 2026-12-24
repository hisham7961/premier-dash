<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a page said from one day on. Kept as it was read; only its wording and its links leave it, when
 * they have been kept as long as they may be.
 */
class ResearchPageVersion extends Model
{
    public const FIRST = 'first';

    public const CHANGED = 'changed';

    /** The page says the same, and this program reads more out of it than before. */
    public const READ_ANEW = 'read_anew';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'links' => 'array', 'signs' => 'array', 'wording_until' => 'immutable_date', 'published_on' => 'immutable_date',
            'modified_on' => 'immutable_date', 'observed_at' => 'immutable_datetime',
        ];
    }

    /** Whether it had words and they were let go of after their time. One that never kept any says nothing of a day. */
    public function wasLetGoOf(): bool
    {
        return $this->wording === null && $this->wording_until !== null;
    }

    /** @return BelongsTo<ResearchPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(ResearchPage::class, 'research_page_id');
    }

    /** @return HasMany<ResearchObservation, $this> */
    public function observations(): HasMany
    {
        return $this->hasMany(ResearchObservation::class);
    }
}
