<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One file of accounting entries: what was in it, who read it in, and whether it counts.
 *
 * The bytes are not kept here. Their digest is, so that the same file is known when it comes back,
 * and the file itself belongs with the company's documents.
 */
class LegalAccountingImport extends Model
{
    use LegalEntityScoped;

    /** Read and shown to somebody. It counts for nothing yet. */
    public const READ = 'read';

    public const ACCEPTED = 'accepted';

    /** Read and never accepted. */
    public const DISCARDED = 'discarded';

    /** Accepted once and taken back, with a reason. */
    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::READ, self::ACCEPTED, self::DISCARDED, self::WITHDRAWN];

    protected $table = 'legal_accounting_imports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'covers_from' => 'date', 'covers_to' => 'date', 'problems' => 'array',
            'accepted_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LegalAccountingEntry::class)->orderBy('line');
    }

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function readBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by')->withTrashed();
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by')->withTrashed();
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }
}
