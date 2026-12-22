<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A file the reader attached to a conversation, and what could be read out of it.
 *
 * The states are the honest part. An attachment is never simply "uploaded": it is one of
 *
 *  - `extracted` — text came out, and the counts say how much;
 *  - `empty` — the file parsed and held nothing;
 *  - `no_text_layer` — a PDF of scanned pages, with no machine-readable text in it at all;
 *  - `unreadable_text` — text came out and was noise, which a subsetted font with no
 *    character map produces, so it is reported as unread rather than quoted as content;
 *  - `unsupported` — the format has no safe reader here;
 *  - `too_large` — past the limit;
 *  - `failed` — the reader threw.
 *
 * Only `extracted` has text. The brief's line is *"do not claim scanned documents were
 * processed successfully when no suitable extraction capability is available"*, and the way to
 * not claim it is to have somewhere to write down that it did not happen.
 */
class AiAttachment extends Model
{
    public const EXTRACTED = 'extracted';

    public const EMPTY = 'empty';

    public const NO_TEXT_LAYER = 'no_text_layer';

    public const UNREADABLE_TEXT = 'unreadable_text';

    public const UNSUPPORTED = 'unsupported';

    public const TOO_LARGE = 'too_large';

    public const FAILED = 'failed';

    /** The reader may no longer see this file's conversation scope. */
    public const WITHHELD = 'withheld';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $attributes = [
        'truncated' => false,
    ];

    protected function casts(): array
    {
        return [
            'company_ids' => 'array',
            'summary' => 'array',
            'flags' => 'array',
            'truncated' => 'boolean',
            'bytes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The row and the bytes go together. A conversation deleted by cascade takes its
        // attachment rows with it, and this takes the files off the disk, so "delete the
        // conversation" does not leave the uploaded spreadsheet sitting in storage.
        static::deleting(function (self $attachment): void {
            /*
             * Unless a legal hold says otherwise — V4 §22 R22.17. A legal document's bytes live in
             * this table, and `legal_documents.ai_attachment_id` is `nullOnDelete`, so without this
             * guard deleting the attachment would take the file off the disk and quietly null the
             * document's reference to it. The hold would then have protected a row describing bytes
             * that are gone. The refusal throws rather than returning false, because a cancelled
             * delete that reports success is how a prune command comes to believe it pruned.
             */
            if ($attachment->legalDocument()->where('legal_hold', true)->exists()) {
                throw new RuntimeException(
                    'This file belongs to a legal document under a legal hold and cannot be deleted.',
                );
            }

            $attachment->discard();
        });
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    /**
     * The legal person this file belongs to, where no conversation does.
     *
     * Exactly one owner is set; see the CHECK in the migration that made
     * `ai_conversation_id` nullable for why that is a constraint rather than a convention.
     */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** The published source this file is a copy of, where neither of the other two owns it. */
    public function legalSource(): BelongsTo
    {
        return $this->belongsTo(LegalSource::class, 'legal_source_id');
    }

    /**
     * The legal identity recorded for these bytes, if any.
     *
     * `withoutGlobalScopes()` because this is asked inside the `deleting` hook, where the question
     * is "does a hold exist anywhere on this file" rather than "does this reader see one". A hold
     * placed by a company the deleter cannot reach is still a hold; resolving the reader's scope
     * here would make the protection depend on who happened to trigger the delete, and a console
     * prune has no reader at all.
     */
    public function legalDocument(): HasOne
    {
        return $this->hasOne(LegalDocument::class, 'ai_attachment_id')->withoutGlobalScopes();
    }

    public function messages(): BelongsToMany
    {
        return $this->belongsToMany(AiMessage::class, 'ai_message_attachments');
    }

    /** @return list<int> */
    public function companyIds(): array
    {
        return array_map(intval(...), $this->company_ids ?? []);
    }

    /**
     * May this reader still use this file?
     *
     * The same test a message gets, deliberately. A reader uploads their own file, so the
     * first instinct is that scope cannot apply to it — but the file was uploaded to answer a
     * question about companies that were in scope then, and an export from one of those
     * companies is exactly the kind of thing that gets attached. The brief names attachments
     * in the revocation rule, so the conservative reading is the one implemented: lose a
     * company, lose the files uploaded while it was in scope.
     *
     * @param  list<int>  $allowed  the companies the reader may see right now
     */
    public function stillReadableBy(array $allowed): bool
    {
        return array_diff($this->companyIds(), $allowed) === [];
    }

    /** Text actually came out of it, so there is something to quote. */
    public function hasText(): bool
    {
        return $this->state === self::EXTRACTED && ($this->text ?? '') !== '';
    }

    /** Remove the stored bytes, keeping the row's account of what was in them. */
    public function discard(): void
    {
        if ($this->path !== null && $this->path !== '') {
            Storage::disk($this->disk())->delete($this->path);
            $this->path = null;
        }
    }

    public function disk(): string
    {
        return (string) config('premier.ai.attachments.disk', 'local');
    }
}
