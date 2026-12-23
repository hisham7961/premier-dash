<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a paper says an account of these books held at the end of a month. */
class LegalBookBalance extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_book_balances';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['on_day' => 'date', 'entered_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by')->withTrashed();
    }

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }
}
