<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing an authority asked to be sent.
 *
 * Found, known to be missing, or still to be looked for. The last two are different answers: one is
 * a gap somebody has looked at, the other is a question nobody has.
 */
class LegalCorrespondenceRequirement extends Model
{
    use LegalEntityScoped;

    public const OUTSTANDING = 'outstanding';

    public const SATISFIED = 'satisfied';

    public const MISSING = 'missing';

    /** @var list<string> */
    public const STATES = [self::OUTSTANDING, self::SATISFIED, self::MISSING];

    protected $table = 'legal_correspondence_requirements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'cited_page' => 'integer',
            'cited_line' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LegalCorrespondence::class, 'legal_correspondence_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /**
     * Whether what was found is still there to send.
     *
     * A document can be retired, or its file removed at the end of its retention, after it was put
     * against the item. The row then still says it was found and there is nothing to enclose.
     */
    public function isAnswered(): bool
    {
        return $this->state === self::SATISFIED
            && $this->document !== null
            && ! $this->document->bytesAreGone()
            && (string) $this->document->state !== LegalDocument::RETIRED;
    }
}
