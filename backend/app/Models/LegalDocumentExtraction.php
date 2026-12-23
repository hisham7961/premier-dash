<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One reading of one legal document: which reader, which revision of it, and what words came out.
 *
 * Never rewritten. A better reader makes another of these beside the first, against the same bytes,
 * and a trigger refuses any change to the words except their removal when the document's retention
 * ends. The words themselves are searched and quoted from; no payload carries them.
 */
class LegalDocumentExtraction extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_document_extractions';

    protected $guarded = ['id'];

    protected $hidden = ['text'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'pages' => 'integer',
            'paged' => 'boolean',
            'characters' => 'integer',
            'truncated' => 'boolean',
            'flags' => 'array',
            'recognition' => 'array',
            'text_discarded_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(LegalDocumentFinding::class, 'legal_document_extraction_id');
    }

    /** The reading as the readers of this module take it, so stored words can be looked at again. */
    public function asText(): DocumentText
    {
        return new DocumentText(
            state: (string) $this->state,
            sourceSha256: (string) $this->source_sha256,
            text: $this->text,
            failure: $this->failure,
            reader: $this->reader,
            readerVersion: $this->reader_version,
            recogniser: $this->recogniser,
            recogniserVersion: $this->recogniser_version,
            pages: $this->pages,
            paged: (bool) $this->paged,
            truncated: (bool) $this->truncated,
            flags: array_values(array_filter((array) $this->flags, is_string(...))),
            recognition: $this->recognition,
        );
    }
}
