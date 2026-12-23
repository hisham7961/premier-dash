<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time a filing was handed to an authority, and what the authority said.
 *
 * No answer is recorded as no answer.
 */
class LegalFilingSubmission extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;
    use LegalEntityScoped;

    /** A person handed it in somewhere else and wrote it down here. */
    public const MANUAL = 'manual';

    public const CONNECTOR = 'connector';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const OUTCOMES = [self::ACCEPTED, self::REJECTED];

    /** A paper or an answer from the authority is on record. */
    public const EVIDENCE = 'authority_evidence';

    /** Somebody says so, and there is no paper here. */
    public const SAID = 'manual_entry';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime', 'outcome_recorded_at' => 'immutable_datetime',
            'outcome_on' => 'date', 'acknowledgement' => 'array', 'said_nothing_to_show' => 'boolean',
        ];
    }

    /** @return BelongsTo<LegalFiling, $this> */
    public function filing(): BelongsTo
    {
        return $this->belongsTo(LegalFiling::class, 'legal_filing_id');
    }

    /** @return BelongsTo<LegalFilingArtifact, $this> */
    public function artifact(): BelongsTo
    {
        return $this->belongsTo(LegalFilingArtifact::class, 'artifact_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'receipt_document_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function outcomeDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'outcome_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function outcomeRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outcome_recorded_by')->withTrashed();
    }
}
