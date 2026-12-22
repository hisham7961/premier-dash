<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * This platform could not read a source, so a person is asked to bring its text.
 *
 * Until they have, what the source says is unknown. Nothing is filled in from elsewhere.
 */
class LegalEvidenceRequest extends Model
{
    public const OPEN = 'open';

    public const ANSWERED = 'answered';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['asked_at' => 'immutable_datetime', 'answered_at' => 'immutable_datetime'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(LegalSourceCheck::class, 'legal_source_check_id');
    }

    public function text(): BelongsTo
    {
        return $this->belongsTo(LegalSourceText::class, 'legal_source_text_id');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by')->withTrashed();
    }
}
