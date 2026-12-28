<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Recognition\NoTextRecognition;
use App\Domain\Ai\Attachments\Recognition\Pictures;
use App\Domain\Ai\Attachments\Recognition\PicturesOfPages;
use App\Domain\Ai\Attachments\Recognition\TextRecognition;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\NoFileScanner;
use App\Domain\Ai\Attachments\Scanning\SetAside;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Support\TemporaryFolder;
use App\Jobs\ReadAttachment;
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
 *     as a label and is never part of a path: *that* is where a `../` goes somewhere. Every file is
 *     sealed on the way in, so what lies on the disk is not what was uploaded.
 *  5. **Scanned**, where a scanner is connected. What it refuses is kept aside unread, and what it
 *     gives no answer about is held unread until it does; where none is connected the row says that
 *     nobody looked.
 *  6. **Read by the reader for its kind**, which executes nothing. Pages that are pictures are looked at
 *     by text recognition where there is one, in the background, and what it reads is kept as recognised.
 *  7. **Defused**, so the application's own markers cannot be forged and the reader is told if
 *     the file tried to address the assistant.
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

    private readonly PicturesOfPages $pictures;

    /** @param iterable<Reader> $readers */
    public function __construct(
        iterable $readers = [],
        private readonly FileScanner $scanner = new NoFileScanner,
        TextRecognition $recognition = new NoTextRecognition,
    ) {
        $this->pictures = new PicturesOfPages($recognition);

        foreach ($readers as $reader) {
            $this->readers[$reader->kind()] = $reader;
        }
    }

    /**
     * Look a table or a statement over at the door: its name, its size, what its bytes are and whether it carries malware.
     * Nothing is stored and nothing is read out of it here. Whoever asks reads its rows with a reader of its own.
     *
     * @return array{name: string, extension: string, bytes: int, sha256: string, path: string}
     *
     * @throws AttachmentRefused
     */
    public function checked(UploadedFile $file, int $most): array
    {
        $bytes = $this->sizeOf($file, $most);
        $name = $this->safeName($file->getClientOriginalName());
        $extension = mb_strtolower($file->getClientOriginalExtension() ?: (string) pathinfo($name, PATHINFO_EXTENSION));
        $kind = AcceptedTypes::STATEMENTS[$extension] ?? null;

        if ($kind === null) {
            throw AttachmentRefused::type($extension, AcceptedTypes::refusalFor($extension) ?? 'not_accepted', array_keys(AcceptedTypes::STATEMENTS));
        }

        $path = (string) $file->getRealPath();
        $mime = $this->sniff($path);

        if (! AcceptedTypes::sniffMatches($kind, $mime)) {
            throw AttachmentRefused::mismatch($extension, $mime);
        }

        $verdict = $this->scanner->scan($path);

        if ($verdict->isQuarantined() || $verdict->isWaiting()) {
            throw $verdict->isQuarantined() ? AttachmentRefused::infected() : AttachmentRefused::scannerSilent();
        }

        return ['name' => $name, 'extension' => $extension, 'bytes' => $bytes, 'sha256' => (string) hash_file('sha256', $path), 'path' => $path];
    }

    /** @throws AttachmentRefused */
    private function sizeOf(UploadedFile $file, int $most): int
    {
        if (! $file->isValid()) {
            throw AttachmentRefused::upload();
        }

        $bytes = (int) $file->getSize();

        return match (true) {
            $bytes <= 0 => throw AttachmentRefused::empty(),
            $bytes > $most => throw AttachmentRefused::tooLarge($bytes, $most),
            default => $bytes,
        };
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

        return $this->ingest(
            $file,
            $user,
            $companies->ids(),
            sprintf('ai-attachments/%d/%d', $user->id, $conversation->id),
            ['ai_conversation_id' => $conversation->id],
        );
    }

    /**
     * Take a file and attach it to a legal entity — V4 §22's document centre.
     *
     * The same pipeline, the same order, the same refusals. §22 forbids a second uploader, and
     * that is why this widens the class rather than copying it: a document centre with its own
     * intake would grow its own accepted-type list, its own byte-sniff and its own injection
     * scanner, and all three would drift from these. A second fence string in particular would
     * mean `Quoted::defuse()` no longer covers the markers in use, and a government letter could
     * forge the application's own voice.
     *
     * Two things differ from a conversation upload, and only two.
     *
     * **No conversation ceiling.** `Limits::perConversation()` bounds how many files one chat may
     * carry, which is sensible for a chat and nonsense for a company's filing cabinet: twenty
     * documents is a fortnight of trading. The size limit and every type check still apply.
     *
     * **A path keyed by the legal entity**, because the file belongs to the legal person and not
     * to whoever happened to upload it. The name is still a generated ULID and the reader's own
     * filename is still never part of a path — that is where a `../` goes somewhere.
     *
     * `$companyIds` is the company scope the document inherits; the caller resolves it from the
     * entity's *verified* links, so an unverified link cannot widen who reaches the file.
     * `AiAttachment::stillReadableBy()` then applies the same revocation rule a chat attachment
     * gets: lose a company, lose the files scoped to it.
     *
     * @param  list<int>  $companyIds
     *
     * @throws AttachmentRefused
     */
    public function storeForLegalEntity(
        int $legalEntityId,
        User $user,
        array $companyIds,
        UploadedFile $file,
    ): AiAttachment {
        return $this->ingest(
            $file,
            $user,
            $companyIds,
            sprintf('legal-documents/%d', $legalEntityId),
            ['legal_entity_id' => $legalEntityId],
            asRecord: true,
        );
    }

    /**
     * Take in a file this application made for a legal entity out of one it holds already.
     *
     * The same intake as for a file that arrived, so what is made here is scanned, sealed and read
     * like any other. It inherits the companies of the file it was made from.
     *
     * @param  list<int>  $companyIds
     *
     * @throws AttachmentRefused
     */
    public function storeMadeForLegalEntity(int $legalEntityId, User $user, array $companyIds, string $name, string $bytes): AiAttachment
    {
        return TemporaryFolder::during(function (string $folder) use ($legalEntityId, $user, $companyIds, $name, $bytes): AiAttachment {
            file_put_contents($folder.'/made', $bytes);

            return $this->storeForLegalEntity($legalEntityId, $user, $companyIds, new UploadedFile($folder.'/made', $name, null, null, true));
        });
    }

    /**
     * Read a stored file again, from the bytes that arrived.
     *
     * Nothing on the row changes: the caller keeps each reading beside the one before, and the
     * original is opened, checked against its hash and closed. A file whose bytes are gone or no
     * longer match is not read at all, because a second reading of different bytes would be filed
     * as a second reading of the same document.
     *
     * @return array{extraction: Extraction, text: ?string, flags: list<string>, source_sha256: string}|null
     */
    public function readAgain(AiAttachment $attachment): ?array
    {
        [$bytes] = $attachment->toHandOver();

        if ($bytes === null) {
            return null;
        }

        // A reader needs a file to open. This is the one moment the plain bytes are outside the stored
        // files after the upload itself, and they are gone whatever happens next.
        $extraction = TemporaryFolder::during(function (string $folder) use ($bytes, $attachment): Extraction {
            file_put_contents($path = $folder.'/file', $bytes);

            return $this->extract($path, (string) $attachment->kind, (string) $attachment->extension, Pictures::Now);
        });

        [$text, $flags] = $this->inspect($extraction->text);

        return [
            'extraction' => $extraction,
            'text' => $text,
            'flags' => $flags,
            'source_sha256' => (string) $attachment->sha256,
        ];
    }

    /**
     * Take in an official text somebody downloaded themselves, and attach it to its legal source.
     *
     * The same intake as every other file. A published law belongs to no company, so the row names
     * none and everybody who may read the source may read it.
     *
     * @throws AttachmentRefused
     */
    public function storeForLegalSource(int $legalSourceId, User $user, UploadedFile $file): AiAttachment
    {
        return $this->ingest(
            $file,
            $user,
            [],
            sprintf('legal-sources/%d', $legalSourceId),
            ['legal_source_id' => $legalSourceId],
            pictures: Pictures::Never,
        );
    }

    /**
     * Take a file that supports the close of one company's books: an Odoo company's, or null where they
     * are the own books of a company that is not on Odoo.
     *
     * Kept as an original, like a document of the entity: the photograph of a receipt is taken, and
     * the bytes are sealed. It belongs to the book and not to a legal entity, because the company may
     * not be linked to one yet, and it is readable by whoever still reaches the company.
     *
     * @throws AttachmentRefused
     */
    public function storeForClosingPeriod(int $closingPeriodId, User $user, ?int $companyId, UploadedFile $file): AiAttachment
    {
        return $this->ingest(
            $file,
            $user,
            $companyId === null ? [] : [$companyId],
            sprintf('closing-documents/%d', $closingPeriodId),
            ['closing_period_id' => $closingPeriodId],
            asRecord: true,
        );
    }

    /**
     * The one path from an uploaded file to bytes on the private disk and a row describing them.
     *
     * Every step either refuses or records, in the order the class docblock sets out. `$owner` is
     * the only thing that differs between the callers, and a database CHECK requires exactly
     * one owner column to be set — a row with neither would be a file nothing reaches and
     * nothing deletes, and a row with both would be a file reachable through two grants.
     *
     * `$asRecord` marks a file kept as an original rather than carried on a question. A picture is
     * accepted then, because the photograph of a notice is the notice even where nothing can read it. On
     * a question it is accepted only where its words can be recognised.
     *
     * @param  list<int>  $companyIds
     * @param  array<string, mixed>  $owner
     *
     * @throws AttachmentRefused
     */
    private function ingest(
        UploadedFile $file,
        User $user,
        array $companyIds,
        string $directory,
        array $owner,
        bool $asRecord = false,
        Pictures $pictures = Pictures::Later,
    ): AiAttachment {
        $bytes = $this->sizeOf($file, Limits::bytes());
        $name = $this->safeName($file->getClientOriginalName());
        $extension = mb_strtolower($file->getClientOriginalExtension() ?: (string) pathinfo($name, PATHINFO_EXTENSION));

        $recognised = ! $asRecord && $pictures !== Pictures::Never && $this->pictures->areRead();
        $refusal = AcceptedTypes::refusalFor($extension, $asRecord, $recognised);
        $kind = AcceptedTypes::kindFor($extension, $asRecord, $recognised);

        if ($refusal !== null || $kind === null) {
            // Turned away for what it is, and not because nothing here could read it.
            $why = $refusal === 'no_text_recognition' && $pictures === Pictures::Never ? 'law_in_a_picture' : $refusal;

            throw AttachmentRefused::type($extension, $why ?? 'not_accepted', AcceptedTypes::extensions($asRecord, $recognised));
        }

        // What the bytes are, not what the client said they are.
        $mime = $this->sniff($file->getRealPath());

        if (! AcceptedTypes::sniffMatches($kind, $mime)) {
            throw AttachmentRefused::mismatch($extension, $mime);
        }

        $hash = (string) hash_file('sha256', $file->getRealPath());
        $path = sprintf(
            '%s/%s.%s',
            $directory,
            (string) Str::ulid(),
            $extension,
        );

        Storage::disk($this->disk())->put($path, AiAttachment::seal((string) file_get_contents($file->getRealPath())), 'private');

        // Scanned and read from the upload's own temporary file: what is on the disk is sealed.
        $verdict = $this->scanner->scan($file->getRealPath());

        $extraction = match (true) {
            $verdict->isQuarantined() => Extraction::unread(AiAttachment::QUARANTINED, 'malware_found'),
            $verdict->isWaiting() => Extraction::unread(AiAttachment::WAITING, AiAttachment::SCAN_AWAITED),
            default => $this->extract($file->getRealPath(), $kind, $extension, $pictures),
        };

        [$text, $flags] = $this->inspect($extraction->text);

        $attachment = AiAttachment::query()->create([
            ...$owner,
            'user_id' => $user->id,
            'company_ids' => $companyIds,
            'original_name' => $name,
            'mime' => $mime,
            'extension' => $extension,
            'bytes' => $bytes,
            'sha256' => $hash,
            'path' => $path,
            'kind' => $kind,
            ...$extraction->columns($flags),
            'text' => $text,
            'encryption' => AiAttachment::SEALED_WITH_APP_KEY,
            ...$verdict->columns(),
            'created_at' => now(),
        ]);

        if ($verdict->isQuarantined()) {
            app(SetAside::class)->tell($attachment, $user);
        }

        // A paper of a legal person is read once it is on record, by whoever puts it there.
        ReadAttachment::soon($attachment, $user);

        return $attachment;
    }

    /** Whether the words on a photograph or a scan can be read here. */
    public function readsPictures(): bool
    {
        return $this->pictures->areRead();
    }

    /**
     * Read one file with the reader for its kind.
     *
     * A reader that throws produces `failed`, not an exception that reaches the request: a
     * malformed file is an ordinary thing for a reader to meet, and the reader uploading it
     * is better served by "this file could not be read" than by a 500.
     *
     * @param  Pictures  $pictures  what is done about pages that are pictures
     */
    public function extract(string $path, string $kind, string $extension, Pictures $pictures = Pictures::Never): Extraction
    {
        $reader = $this->readers[$kind] ?? null;

        if ($reader === null) {
            return Extraction::unread(AiAttachment::UNSUPPORTED, 'no_reader');
        }

        try {
            return $this->pictures->after(
                $reader->read($path, $extension)->readBy($reader->kind(), $reader->version()),
                $path,
                $extension,
                $pictures,
            );
        } catch (Throwable $e) {
            report($e);

            return Extraction::unread(AiAttachment::FAILED, 'reader_error', ['error' => class_basename($e)])
                ->readBy($reader->kind(), $reader->version());
        }
    }

    /**
     * What a question may carry: this reader's own attachments, on this conversation, that
     * they may still see.
     *
     * @param  list<int>  $ids  as the client named them. Untrusted.
     * @param  ReadScope  $scope  what the reader may see right now
     * @return list<AiAttachment>
     *
     * @throws AttachmentRefused
     */
    public function forQuestion(AiConversation $conversation, User $user, array $ids, ReadScope $scope): array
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
            ->with('messages.sources')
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
            if (! $scope->permitsFile($row)) {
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
     * @return list<AiAttachment>
     */
    public function listFor(AiConversation $conversation, ReadScope $scope): array
    {
        return AiAttachment::query()
            ->with('messages.sources')
            ->where('ai_conversation_id', $conversation->id)
            ->orderByDesc('id')
            ->get()
            ->map(function (AiAttachment $attachment) use ($scope): AiAttachment {
                if ($scope->permitsFile($attachment)) {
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
