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
 * No answer is recorded as no answer. Where it was sent from here, the authority's system can be asked,
 * and what it answers is kept as it came, whether or not a decision can be read in it.
 *
 * @property list<array<string, mixed>> $heard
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

    /** What came of asking the authority's system about it the last time. */
    public const DECIDED = 'decided';

    public const UNDECIDED = 'undecided';

    public const SILENT = 'no_answer';

    public const UNREAD = 'not_understood';

    protected $guarded = ['id'];

    protected $attributes = ['heard' => '[]'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime', 'outcome_recorded_at' => 'immutable_datetime',
            'outcome_on' => 'date', 'acknowledgement' => 'array', 'said_nothing_to_show' => 'boolean',
            'asked_at' => 'immutable_datetime', 'ask_again_at' => 'immutable_datetime', 'heard' => 'array',
        ];
    }

    /** This platform handed it over, and did not only write down that somebody did. */
    public function wasSentFromHere(): bool
    {
        return $this->channel === self::CONNECTOR;
    }

    /** @return array<string, mixed>|null the last thing the authority's system answered about it */
    public function lastHeard(): ?array
    {
        return $this->heard === [] ? null : $this->heard[array_key_last($this->heard)];
    }

    /** @return array{en: string, ar: string} what came of asking about it, to be read after who asked and when */
    public static function describeAsking(string $cameTo): array
    {
        return match ($cameTo) {
            self::DECIDED => ['en' => 'It has decided.', 'ar' => 'بتّت الجهة فيه.'],
            self::UNDECIDED => ['en' => 'It has not decided yet.', 'ar' => 'لم تبتّ الجهة فيه بعد.'],
            self::SILENT => ['en' => 'Its system did not answer.', 'ar' => 'لم يردّ نظام الجهة.'],
            self::UNREAD => [
                'en' => 'It answered, and this platform cannot take the answer for a decision.',
                'ar' => 'ردّ نظام الجهة، ولا يمكن لهذه المنصة أن تعدّ ردّه قراراً.',
            ],
        };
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

    /** @return BelongsTo<User, $this> whoever asked the authority's system last, and nobody where this platform did by itself */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }
}
