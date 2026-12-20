<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Taking a file in, reading it, and keeping it where it belongs.
 *
 * The order matters, and every step in it either refuses or records:
 *
 *  1. **How many already?** A conversation has a ceiling. Checked first, because the cheapest
 *     refusal is the one that happens before the bytes are written.
 *  2. **How big?** Checked against the configured limit before anything is read.
 *  3. **What is it, really?** The extension says what it claims; `fileinfo` says what the
 *     bytes are. Both have to agree, and the client's own content-type header is consulted
 *     nowhere.
 *  4. **Stored on the private disk**, under a generated name. The reader's file name is kept
 *     as a label and is never part of a path: *that* is where a `../` goes somewhere.
 *  5. **Read by the reader for its kind**, which executes nothing.
 *  6. **Scanned and defused**, so the application's own markers cannot be forged and the
 *     reader is told if the file tried to address the assistant.
 *
 * What this class never does is let an upload touch business data. *"Uploaded files are
 * supplementary analysis material. They must not overwrite imported Odoo records."* There is
 * no path from here into a sync table, a KPI, or anything an analytic query reads. An
 * attachment's figures are the attachment's figures.
 */
final class Attachments
{
    /** @var array<string, Reader> keyed by kind */
    private array $readers = [];

    /** @param iterable<Reader> $readers */
    public function __construct(iterable $readers = [])
    {
        foreach ($readers as $reader) {
            $this->readers[$reader->kind()] = $reader;
        }
    }

    /**
     * Take a file and attach it to a conversation.
     *
     * @throws AttachmentRefused
     */
    public function store(
        AiConversation $conversation,
        User $user,
        CompanyContext $companies,
        UploadedFile $file,
    ): AiAttachment {
        if ($this->countFor($conversation) >= Limits::perConversation()) {
            throw AttachmentRefused::tooMany(Limits::perConversation());
        }

        if (! $file->isValid()) {
            throw AttachmentRefused::upload();
        }

        $bytes = (int) $file->getSize();

        if ($bytes <= 0) {
            throw AttachmentRefused::empty();
        }

        if ($bytes > Limits::bytes()) {
            throw AttachmentRefused::tooLarge($bytes, Limits::bytes());
        }

        $name = $this->safeName($file->getClientOriginalName());
        $extension = mb_strtolower($file->getClientOriginalExtension() ?: (string) pathinfo($name, PATHINFO_EXTENSION));

        $refusal = AcceptedTypes::refusalFor($extension);

        if ($refusal !== null) {
            throw AttachmentRefused::type($extension, $refusal);
        }

        $kind = AcceptedTypes::kindFor($extension);

        if ($kind === null) {
            throw AttachmentRefused::type($extension, 'not_accepted');
        }

        // What the bytes are, not what the client said they are.
        $mime = $this->sniff($file->getRealPath());

        if (! AcceptedTypes::sniffMatches($kind, $mime)) {
            throw AttachmentRefused::mismatch($extension, $mime);
        }

        $hash = (string) hash_file('sha256', $file->getRealPath());
        $path = sprintf(
            'ai-attachments/%d/%d/%s.%s',
            $user->id,
            $conversation->id,
            (string) Str::ulid(),
            $extension,
        );

        Storage::disk($this->disk())->put($path, (string) file_get_contents($file->getRealPath()), 'private');

        $extraction = $this->extract(
            Storage::disk($this->disk())->path($path),
            $kind,
            $extension,
        );

        [$text, $flags] = $this->inspect($extraction->text);

        return AiAttachment::query()->create([
            'ai_conversation_id' => $conversation->id,
            'user_id' => $user->id,
            'company_ids' => $companies->ids(),
            'original_name' => $name,
            'mime' => $mime,
            'extension' => $extension,
            'bytes' => $bytes,
            'sha256' => $hash,
            'path' => $path,
            'kind' => $kind,
            'state' => $extraction->state,
            'failure' => $extraction->failure,
            'pages' => $extraction->pages,
            'rows' => $extraction->rows,
            'columns' => $extraction->columns,
            'sheets' => $extraction->sheets,
            'text' => $text,
            'truncated' => $extraction->truncated,
            'summary' => $extraction->summary === [] ? null : $extraction->summary,
            'flags' => $flags === [] ? null : $flags,
            'created_at' => now(),
        ]);
    }

    /**
     * Read one file with the reader for its kind.
     *
     * A reader that throws produces `failed`, not an exception that reaches the request: a
     * malformed file is an ordinary thing for a reader to meet, and the reader uploading it
     * is better served by "this file could not be read" than by a 500.
     */
    public function extract(string $path, string $kind, string $extension): Extraction
    {
        $reader = $this->readers[$kind] ?? null;

        if ($reader === null) {
            return Extraction::unread(AiAttachment::UNSUPPORTED, 'no_reader');
        }

        try {
            return $reader->read($path, $extension);
        } catch (Throwable $e) {
            report($e);

            return Extraction::unread(AiAttachment::FAILED, 'reader_error', ['error' => class_basename($e)]);
        }
    }

    /**
     * What a question may carry: this reader's own attachments, on this conversation, that
     * they may still see.
     *
     * @param  list<int>  $ids  as the client named them. Untrusted.
     * @param  list<int>  $allowed  the companies the reader may see right now
     * @return list<AiAttachment>
     *
     * @throws AttachmentRefused
     */
    public function forQuestion(AiConversation $conversation, User $user, array $ids, array $allowed): array
    {
        if ($ids === []) {
            return [];
        }

        /*
         * The permission that gates uploading and downloading gates asking as well.
         *
         * `ai.use_attachments` was put on the three `attachments` routes, which is where a file
         * is put in and taken out — and the route that hands it to a model is not one of them.
         * `POST /ai/conversations/ask` takes `attachment_ids` and sits behind `ai.use` alone, so
         * a reader whose attachment grant had been withdrawn could no longer download the file
         * they uploaded and could still ask the assistant to read it back to them. That is §31's
         * sentence about recovering restricted data through old conversations and attachments,
         * and the grant is checked here rather than on the route so that every present and
         * future caller of this method is covered by the same line.
         */
        if (! $user->hasPermission(Permissions::AI_USE_ATTACHMENTS)) {
            throw AttachmentRefused::notPermitted();
        }

        if (count($ids) > Limits::perQuestion()) {
            throw AttachmentRefused::tooManyOnQuestion(Limits::perQuestion());
        }

        $rows = AiAttachment::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();

        if ($rows->count() !== count(array_unique($ids))) {
            // An id that is not this reader's, or not on this conversation, is not reported as
            // forbidden: it is reported as not found, so nothing is learned from the asking.
            throw AttachmentRefused::missing();
        }

        foreach ($rows as $row) {
            if (! $row->stillReadableBy($allowed)) {
                throw AttachmentRefused::withheld();
            }
        }

        return $rows->all();
    }

    /** How many files this conversation already holds. */
    public function countFor(AiConversation $conversation): int
    {
        return AiAttachment::query()->where('ai_conversation_id', $conversation->id)->count();
    }

    /**
     * The attachments on a conversation, as the screen shows them.
     *
     * @param  list<int>  $allowed
     * @return list<AiAttachment>
     */
    public function listFor(AiConversation $conversation, array $allowed): array
    {
        return AiAttachment::query()
            ->where('ai_conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->get()
            ->map(function (AiAttachment $attachment) use ($allowed): AiAttachment {
                if ($attachment->stillReadableBy($allowed)) {
                    return $attachment;
                }

                /*
                 * Same shape as a withheld message, built the way `Conversations::withhold()`
                 * says it should be: from what is safe to keep rather than by crossing out
                 * what is not.
                 *
                 * Nulling named fields leaked the field nobody thought to name.
                 * `original_name` was not on the list and `AttachmentView::present()` returns
                 * it verbatim, so a file uploaded under a company the reader has since lost
                 * came back as `Al-Noor Medical Group statement.pdf` — the customer named in
                 * the one response that exists to say the reader may not see this. A field
                 * added later would have leaked the same way, which is why this is now an
                 * allowlist: the shape survives and the content does not.
                 *
                 * The extension and the byte count stay. A shape is not a name, and a reader
                 * who can see that something was withheld is better served by knowing it was a
                 * 2 MB PDF than by being shown nothing at all.
                 */
                $withheld = $attachment->newInstance([], true);

                $withheld->forceFill([
                    // Kept: the shape of the thing, and nothing it said.
                    'id' => $attachment->id,
                    'ai_conversation_id' => $attachment->ai_conversation_id,
                    'extension' => $attachment->extension,
                    'mime' => $attachment->mime,
                    'bytes' => $attachment->bytes,
                    'kind' => $attachment->kind,
                    'created_at' => $attachment->created_at,
                    'state' => AiAttachment::WITHHELD,

                    // Named for what it is, not for what it was called. The flag is what the
                    // screen reads to say "the name is withheld" rather than "there is no
                    // name", mirroring the title / title_withheld pair a withheld conversation
                    // already carries.
                    'original_name' => null,
                    'name_withheld' => true,

                    // Everything else, absent by name. Written out rather than left off,
                    // because strict attribute access turns a field this copy does not carry
                    // into a 500 on the one response that was meant to withhold something —
                    // and because a reader of this method should be able to see that the list
                    // is complete.
                    'user_id' => null,
                    'company_ids' => [],
                    'sha256' => null,
                    'path' => null,
                    'text' => null,
                    'summary' => null,
                    'flags' => null,
                    'failure' => null,
                    'pages' => null,
                    'rows' => null,
                    'columns' => null,
                    'sheets' => null,
                    'truncated' => false,
                ]);

                $withheld->syncOriginal();

                return $withheld;
            })
            ->all();
    }

    /**
     * Keep the structural markers from being forged, and note what tried to address the
     * assistant.
     *
     * @return array{0: ?string, 1: list<string>}
     */
    private function inspect(?string $text): array
    {
        if ($text === null || $text === '') {
            return [null, []];
        }

        [$defused, $defusedFlags] = Quoted::defuse($text);

        return [$defused, [...Quoted::scan($defused), ...$defusedFlags]];
    }

    /**
     * The reader's own file name, made safe to display and useless as a path.
     *
     * Directory separators and dot segments go, control characters go, and the length is
     * bounded. The result is never used to build a path — the stored path is generated — so
     * this is about what a screen renders, and about not writing a name into a log that a
     * terminal then interprets.
     */
    private function safeName(string $name): string
    {
        $base = basename(str_replace(['\\', "\0"], ['/', ''], $name));
        $base = preg_replace('/[\x00-\x1F\x7F]/u', '', $base) ?? $base;
        $base = ltrim($base, '.');
        $base = trim($base);

        if ($base === '' || ! mb_check_encoding($base, 'UTF-8')) {
            return 'file';
        }

        return mb_strimwidth($base, 0, 180, '…');
    }

    /** What these bytes actually are. */
    private function sniff(string|false $path): string
    {
        if ($path === false || ! is_file($path)) {
            return 'application/octet-stream';
        }

        $info = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $info->file($path);

        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }

    private function disk(): string
    {
        return (string) config('premier.ai.attachments.disk', 'local');
    }
}
