<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a person did outside this platform after it was allowed, with the paper that shows it.
 *
 * It is the only thing that says a contract is signed or a payment was made. There is no row without
 * an approval of exactly that act and none without a document, and the table refuses both.
 */
class LegalOutwardOutcome extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['subject_id' => 'integer', 'done_on' => 'immutable_date'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
