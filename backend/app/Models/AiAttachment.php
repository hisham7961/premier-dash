<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Attachments\Recognition\OnRecord;
use App\Domain\Ai\Attachments\Scanning\NoFileScanner;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A file the reader attached to a conversation, and what could be read out of it.
 *
 * The states are the honest part. An attachment is never simply "uploaded": it is one of
 *
 *  - `extracted` — text came out, and the counts say how much;
 *  - `empty` — the file parsed and held nothing;
 *  - `no_text_layer` — a photograph or a PDF of scanned pages out of which no words came, because no
 *    text recognition is connected or because it found none. `failure` says which;
 *  - `unreadable_text` — text came out and was noise, which a subsetted font with no
 *    character map produces, so it is reported as unread rather than quoted as content;
 *  - `unsupported` — the format has no safe reader here;
 *  - `too_large` — past the limit;
 *  - `failed` — the reader threw;
 *  - `waiting` — nothing has read it yet, because the malware scan has not looked at it or because its
 *    turn has not come. `failure` says which;
 *  - `quarantined` — a malware scan found something, so it was not read and cannot be opened.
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

    /** Nothing has read it yet. {@see self::SCAN_AWAITED} and {@see self::READING_QUEUED} say why. */
    public const WAITING = 'waiting';

    /** A scanner is connected and has not looked at it, so it opens for nobody. */
    public const SCAN_AWAITED = 'scan_awaited';

    /** It is read in the background, and what is in it appears when that is done. */
    public const READING_QUEUED = 'reading_queued';

    /** That was begun or promised, and stopped before it was done. */
    public const READING_CUT_OFF = 'reading_cut_off';

    /** A scanner found something in it. Kept, shut, and read by nothing. */
    public const QUARANTINED = 'quarantined';

    /** What a person decided about a file the scanner found something in. Neither opens it. */
    public const KEPT = 'kept';

    public const DESTROYED = 'destroyed';

    /** Where a file belongs. One of these is filled, and none only on a file set aside. */
    private const PLACES = ['ai_conversation_id', 'legal_entity_id', 'closing_period_id', 'legal_source_id'];

    /** The bytes on the disk are encrypted with the application's own key. */
    public const SEALED_WITH_APP_KEY = 'app_key';

    /** The reader may no longer see this file's conversation scope. */
    public const WITHHELD = 'withheld';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $attributes = [
        'truncated' => false,
        'scan_state' => 'not_scanned',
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
            'scanned_at' => 'datetime',
            'scan_tried_at' => 'datetime',
            'set_aside_decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        /*
         * What was stored stays what was stored. The hash never changes and the path is only ever
         * cleared, by `discard()`. A trigger in the database says the same to a write that does not
         * pass through here.
         */
        static::updating(function (self $attachment): void {
            if ($attachment->isDirty('sha256')) {
                throw new RuntimeException('The recorded hash of a stored file cannot be changed.');
            }

            if ($attachment->isDirty('path') && $attachment->path !== null) {
                throw new RuntimeException('A stored file cannot be repointed at other bytes. Record a new version instead.');
            }
        });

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

    /** The financial close this file supports, where it was attached to one. */
    public function closingPeriod(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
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

    /** Whether words of it were recognised from a picture, so that a figure among them can be a wrong one. */
    public function readFromAPicture(): bool
    {
        return $this->state === self::EXTRACTED && OnRecord::of($this)->gaveWords();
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
     * A paper in the file of a legal person is also open to whoever was given that file as a whole
     * ({@see LegalEntityContext::givenWhole()}), as far as it was filed under companies of that
     * same legal person.
     *
     * @param  list<int>  $allowed  the companies the reader may see right now
     */
    public function stillReadableBy(array $allowed): bool
    {
        $missing = array_diff($this->companyIds(), $allowed);

        return $missing === [] || ($this->legal_entity_id !== null
            && array_diff($missing, app(LegalEntityContext::class)->givenWhole()[(int) $this->legal_entity_id] ?? []) === []);
    }

    /**
     * The same rule, asked of the database, so that a search never fetches what it may not show.
     *
     * @param  list<int>  $allowed
     */
    public function scopeStillReadableWith(Builder $query, array $allowed): Builder
    {
        $table = $this->getTable();
        $given = array_keys(app(LegalEntityContext::class)->givenWhole());

        return $query->whereRaw(
            "NOT EXISTS (SELECT 1 FROM json_array_elements_text({$table}.company_ids) AS held (id)"
            .' WHERE held.id::bigint <> ALL (?::bigint[])'
            ." AND NOT EXISTS (SELECT 1 FROM legal_entity_companies AS own WHERE own.legal_entity_id = {$table}.legal_entity_id"
            ." AND own.company_id = held.id::bigint AND own.link_state = 'verified' AND own.legal_entity_id = ANY (?::bigint[])))",
            array_map(static fn (array $ids): string => '{'.implode(',', array_map(intval(...), $ids)).'}', [$allowed, $given]),
        );
    }

    /** Who decided what becomes of it, where the scan found something. */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_aside_decided_by')->withTrashed();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Text came out of it and may be quoted. Not from a file that is held, whenever it was read. */
    public function hasText(): bool
    {
        return $this->standing() === self::EXTRACTED && ($this->text ?? '') !== '';
    }

    public function isQuarantined(): bool
    {
        return $this->state === self::QUARANTINED || $this->scan_state === 'quarantined';
    }

    /** Something tried to read it, however that ended. Not while it waits, and never where a scan found something. */
    public function hasBeenRead(): bool
    {
        return ! in_array($this->state, [self::WAITING, self::QUARANTINED], true);
    }

    /**
     * Held, because a scanner is connected and has not looked at it.
     *
     * Asked of the scanner and not of the row, so that switching one on holds what came before it as
     * well, and switching it off lets go of what it never got to.
     */
    public function awaitsAScan(): bool
    {
        return $this->scan_state === 'not_scanned' && $this->path !== null && ! NoFileScanner::standsIn();
    }

    /** What there is to say of it now: that it is held, before how reading it once ended. */
    public function standing(): string
    {
        return $this->awaitsAScan() ? self::WAITING : (string) $this->state;
    }

    /** Why it waits, or why nothing could be read. */
    public function whyUnread(): ?string
    {
        return $this->awaitsAScan() ? self::SCAN_AWAITED : $this->failure;
    }

    /** Bytes as they are written to the disk: encrypted, so that reading the disk reads nothing. */
    public static function seal(string $plain): string
    {
        return Crypt::encryptString($plain);
    }

    /** What was sealed, or null where no key of this application opens it. */
    public static function unsealed(string $sealed): ?string
    {
        try {
            return Crypt::decryptString($sealed);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * The file exactly as it arrived, or why it cannot be had.
     *
     * The only place a sealed file is opened. Whoever calls this has already asked whether the
     * reader may have it, and hashes the answer against `sha256` before using it: a seal that opens
     * says the bytes were written by this application, not that they are the ones that arrived.
     *
     * @return array{0: ?string, 1: ?string} the bytes, or null and one of `bytes_discarded`,
     *                                       `file_missing`, `seal_broken`
     */
    public function originalBytes(): array
    {
        if ($this->path === null || $this->path === '') {
            return [null, 'bytes_discarded'];
        }

        $stored = Storage::disk($this->disk())->get($this->path);

        if ($stored === null) {
            return [null, 'file_missing'];
        }

        if ($this->encryption === null) {
            // From before every file was sealed. It may have been sealed since this row was read.
            return [hash_equals((string) $this->sha256, hash('sha256', $stored)) ? $stored : self::unsealed($stored) ?? $stored, null];
        }

        $plain = self::unsealed($stored);

        // Either the bytes were altered or the key they were sealed with is gone. Both mean the
        // original cannot be produced, and neither is an empty file.
        return $plain === null ? [null, 'seal_broken'] : [$plain, null];
    }

    /**
     * The file as it may be handed to a person: not set aside, not waiting for its scan, and still the
     * one that arrived.
     *
     * @return array{0: ?string, 1: ?string} the bytes, or null and `quarantined:file`, `waiting:scan` or
     *                                       `integrity:` with the reason
     */
    public function toHandOver(): array
    {
        if ($this->isQuarantined()) {
            return [null, 'quarantined:file'];
        }

        [$bytes, $why] = $this->intact();

        // What is gone or altered is said to be, and not that it waits for a scan that never comes.
        return $bytes !== null && $this->awaitsAScan() ? [null, 'waiting:scan'] : [$bytes, $why];
    }

    /**
     * The file where it is still the one that arrived, whether or not anybody may open it.
     *
     * For what compares it with a hash and for what scans it. One read serves both the check and the
     * copy, so what is handed on is what was checked and not what was on the disk a moment later.
     *
     * @return array{0: ?string, 1: ?string} the bytes, or null and `integrity:` with the reason
     */
    public function intact(): array
    {
        [$bytes, $why] = $this->originalBytes();

        return match (true) {
            // `bytes_discarded` is retention having taken them, an honest state and not a tampering
            // finding. The others are findings: a caller must be able to tell them apart.
            $bytes === null => [null, 'integrity:'.$why],
            // Timing-safe, like every other digest comparison in this codebase.
            ! hash_equals((string) $this->sha256, hash('sha256', $bytes)) => [null, 'integrity:hash_mismatch'],
            default => [$bytes, null],
        };
    }

    /**
     * Take it away from where it was, for somebody who brought it and wants it gone.
     *
     * One the scan found something in stays, without a place of its own: what becomes of it is decided
     * by whoever runs the platform, and taking away a conversation is no way round that.
     */
    public function letGo(): void
    {
        if ($this->isQuarantined() && $this->path !== null) {
            $this->messages()->detach();
            $this->forceFill(array_fill_keys(self::PLACES, null))->save();

            return;
        }

        $this->delete();
    }

    /**
     * Remove the stored bytes, keeping the row's account of what was in them.
     *
     * Asks about a hold itself rather than trusting whoever called it, because the file goes from
     * the disk and nothing brings it back. For the same reason it goes only once the database has
     * agreed: a transaction that fails afterwards would leave a row pointing at nothing.
     */
    public function discard(): void
    {
        if ($this->path === null || $this->path === '') {
            return;
        }

        if ($this->exists && $this->legalDocument()->where('legal_hold', true)->exists()) {
            throw new RuntimeException('This file belongs to a legal document under a legal hold and cannot be removed.');
        }

        [$disk, $path] = [$this->disk(), $this->path];
        $this->path = null;

        DB::afterCommit(static fn (): bool => Storage::disk($disk)->delete($path));
    }

    public function disk(): string
    {
        return (string) config('premier.ai.attachments.disk', 'local');
    }
}
