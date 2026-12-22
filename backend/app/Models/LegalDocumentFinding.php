<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A clause that was found in a document, quoted, or the record that none of its kind was found.
 *
 * Proposed until a person confirms or rejects it. A duty can rest only on a confirmed one, and the
 * database says so as well.
 */
class LegalDocumentFinding extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const CONFIRMED = 'confirmed';

    public const REJECTED = 'rejected';

    /** @var list<string> */
    public const REVIEW_STATES = [self::PROPOSED, self::CONFIRMED, self::REJECTED];

    protected $table = 'legal_document_findings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'found' => 'boolean',
            'cited_page' => 'integer',
            'cited_line' => 'integer',
            'stated_on' => 'date',
            'stated_days' => 'integer',
            'reviewed_at' => 'datetime',
            'discarded_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function extraction(): BelongsTo
    {
        return $this->belongsTo(LegalDocumentExtraction::class, 'legal_document_extraction_id');
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function scopeAwaitingReview(Builder $query): Builder
    {
        return $query->where('review_state', self::PROPOSED);
    }

    /** The same clause with the same words, whichever reading found it. */
    public function identity(): string
    {
        return self::identityOf((string) $this->clause, $this->quote);
    }

    public static function identityOf(string $clause, ?string $quote): string
    {
        return hash('sha256', $clause."\n".trim(preg_replace('/\s+/u', ' ', (string) $quote) ?? ''));
    }
}
