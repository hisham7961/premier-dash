<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody's word, approved by another, that a month of these books is complete on what it rested on then. */
class LegalBookAttestation extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_book_attestations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['month' => 'date', 'asked_at' => 'datetime', 'approved_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
