<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One move a correspondence thread made, and what authorised it — V4 §23, R23.14 and R23.15.
 *
 * There is no `LegalEntityScoped` here and the omission is deliberate: the row carries
 * `legal_entity_id` only so the composite foreign key can pin it to its thread's legal person, and
 * it is reached through `LegalCorrespondence::events()`, which is already scoped. Adding the trait
 * would mean a second global scope resolving the same context on a relation query, and
 * `LegalSchemaScopeTest` would then require the column to behave as a scope column rather than as
 * the foreign-key half it is.
 *
 * ## Why the proof is here and not on the thread
 *
 * A thread's state is a summary; the proof belongs to the *assertion that moved it*. An exchange
 * that went sent → rejected → closed has one receipt for the send and a different letter for the
 * rejection, and a column pair on the thread could hold only the last one. The database CHECK
 * refuses an external move with neither a stamped receipt document nor a reference, a receiving
 * party and a date, which is R23.15 held where a direct insert also meets it.
 */
class LegalCorrespondenceEvent extends Model
{
    protected $table = 'legal_correspondence_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'acted_at' => 'datetime',
            'proof_received_on' => 'date',
        ];
    }

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LegalCorrespondence::class, 'legal_correspondence_id');
    }

    public function actedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by')->withTrashed();
    }

    /** The decision this move rests on: a reply becoming approved, and the send that spends it. */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    /** The stamped receipt, where the proof is a document rather than a counter reference. */
    public function proofDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'proof_document_id');
    }

    public function assertsSomethingExternal(): bool
    {
        return CorrespondenceVocabulary::isExternal((string) $this->to_state);
    }

    /** Does this row carry what R23.15 requires for the claim it makes? */
    public function hasProof(): bool
    {
        if ($this->proof_document_id !== null) {
            return true;
        }

        return $this->proof_reference !== null
            && $this->proof_party !== null
            && $this->proof_received_on !== null;
    }
}
