<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Why somebody placed a hold on a document, lifted it, or took the document out of use.
 *
 * The document says where it stands. This says how it came to, in the words of whoever decided it,
 * and is still there to read when the hold has been lifted. A row is added and never changed.
 */
class LegalDocumentDecision extends Model
{
    use LegalEntityScoped;

    public const HOLD_PLACED = 'hold_placed';

    public const HOLD_LIFTED = 'hold_lifted';

    public const RETIRED = 'retired';

    public $timestamps = false;

    protected $table = 'legal_document_decisions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
