<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One time somebody was asked to step in on an obligation, by a person or by an unanswered notice. */
class LegalObligationEscalation extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'raised_at' => 'immutable_datetime',
            'answered_at' => 'immutable_datetime',
        ];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    /** Null when nobody answered a notice and the platform raised it itself. */
    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by')->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_to')->withTrashed();
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by')->withTrashed();
    }
}
