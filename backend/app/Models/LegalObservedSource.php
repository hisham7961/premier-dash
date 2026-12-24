<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What is known of a source that was found and not entered. The source itself is the row of the registry it belongs to. */
class LegalObservedSource extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'language_was_said' => 'boolean',
            'misses' => 'integer',
            'published_on' => 'immutable_date',
            'modified_on' => 'immutable_date',
            'effective_on' => 'immutable_date',
            'found_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
            'next_look_at' => 'immutable_datetime',
            'taken_up_at' => 'immutable_datetime',
            'reading_decided_at' => 'immutable_datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_up_by')->withTrashed();
    }
}
