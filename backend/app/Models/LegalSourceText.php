<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Support\Reading\SourceDigest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * What a source said on one day, in its own words, kept once and never edited.
 *
 * A digest alone can say that two texts differ and never what differs, so the words are kept beside
 * it. Where the source's terms do not allow that, the row says `not_kept` and holds the digests only.
 * It is read back through {@see self::words()}, which will not hand over words that no longer match.
 */
class LegalSourceText extends Model
{
    public const FETCHED = 'fetched';

    public const UPLOADED = 'uploaded';

    public const TYPED = 'typed';

    /** The words came out and are kept. */
    public const READ = 'read';

    /** The words came out and the source's terms do not let this platform keep them. */
    public const NOT_KEPT = 'not_kept';

    public const NO_TEXT_LAYER = 'no_text_layer';

    public const UNREADABLE = 'unreadable_text';

    public const EMPTY = 'empty';

    public const UNSUPPORTED = 'unsupported';

    public const FAILED = 'failed';

    /** The states that hold something a later text can be compared with. */
    public const COMPARABLE = [self::READ, self::NOT_KEPT];

    public const STATES = [
        ...self::COMPARABLE, self::NO_TEXT_LAYER, self::UNREADABLE, self::EMPTY, self::UNSUPPORTED, self::FAILED,
    ];

    /** Marks the assistant uses itself, such as `[[1]]`. A law may hold them by accident. */
    private const ONLY_SHAPES = ['reference_shape', 'fence_shape'];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'obtained_at' => 'immutable_datetime',
            'flags' => 'array',
            'truncated' => 'boolean',
            'bytes' => 'integer',
            'pages' => 'integer',
            'picture_pages' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('A kept source text is what a source said on a day and is never changed.');
        });

        static::deleting(static function (): never {
            throw new LogicException('A kept source text is evidence and is never deleted.');
        });
    }

    /** Whether words in it try to tell an assistant what to do. They stay in the text, and nothing acts on them. */
    public function addressesAnAssistant(): bool
    {
        return array_diff($this->flags ?? [], self::ONLY_SHAPES) !== [];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(LegalSourceCheck::class, 'legal_source_check_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(AiAttachment::class, 'ai_attachment_id');
    }

    public function obtainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'obtained_by')->withTrashed();
    }

    /** Whether the words are still the ones that were kept. True of a row that never held any. */
    public function isIntact(): bool
    {
        return $this->body === null || hash_equals((string) $this->body_digest, SourceDigest::content($this->body));
    }

    /**
     * The words, or null where there are none or where they are no longer the ones that were kept. Those of a
     * page that was found by itself stand with the shared copy, for as long as that one keeps them.
     */
    public function words(): ?string
    {
        if ($this->research_page_version_id !== null) {
            $words = $this->pageVersion?->wording;

            return $words !== null && hash_equals((string) $this->normalised_digest, SourceDigest::normalised($words)) ? $words : null;
        }

        return $this->isIntact() ? $this->body : null;
    }

    public function pageVersion(): BelongsTo
    {
        return $this->belongsTo(ResearchPageVersion::class, 'research_page_version_id');
    }
}
