<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved version of the words of a reply.
 *
 * Never changed once saved, which a trigger holds. An approval names a version by the hash of its
 * text, and what was approved has to be there to read again.
 */
class LegalCorrespondenceDraft extends Model
{
    use LegalEntityScoped;

    /** Put together by the platform from what is on file. Nobody's words yet. */
    public const COMPOSED = 'composed';

    public const WRITTEN = 'written';

    /** @var list<string> */
    public const METHODS = [self::COMPOSED, self::WRITTEN];

    public $timestamps = false;

    protected $table = 'legal_correspondence_drafts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'paragraphs' => 'array',
            'unsupported' => 'integer',
            'gaps' => 'integer',
            'authored_at' => 'datetime',
        ];
    }

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LegalCorrespondence::class, 'legal_correspondence_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authored_by')->withTrashed();
    }
}
