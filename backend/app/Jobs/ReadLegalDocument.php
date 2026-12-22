<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\DocumentReadings;
use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Jobs\Contracts\LegalWork;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read a stored document again.
 *
 * The place where the two halves meet: opening a file and getting words out of it is the upload
 * pipeline's, and keeping a reading and proposing values from it is the legal module's, which may
 * not call the pipeline itself.
 *
 * Asked for by a person, when a better reader has arrived or a text recognition service has been
 * connected. It adds a reading beside the ones already there and replaces nothing that somebody
 * decided.
 */
final class ReadLegalDocument implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> A file that could not be read is said to be unread, and somebody asks again from its page. */
    public array $backoff = [];

    public int $timeout = 300;

    public function __construct(
        public readonly int $legalEntityId,
        public readonly int $documentId,
        public readonly ?int $askedBy = null,
    ) {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-document-reading:'.$this->documentId;
    }

    public function uniqueFor(): int
    {
        return 300;
    }

    public function handle(
        Attachments $files,
        DocumentReadings $readings,
        CorrespondenceThread $letters,
        LegalEntityContext $context,
    ): void {
        // The queue runs as nobody. The person who asked was allowed to, and everything below is
        // about the one document of the one legal person they named, privileged or not.
        $context->runUpkeepOf($this->legalEntityId, function () use ($files, $readings, $letters): void {
            $document = LegalDocument::query()->with('attachment')->find($this->documentId);
            $attachment = $document?->attachment;

            if ($attachment === null) {
                return;
            }

            $again = $files->readAgain($attachment);

            // Set aside by a scan, removed by retention, or no longer the file that arrived. None of
            // those is a reading of this document, so none is recorded as one.
            if ($again === null) {
                return;
            }

            DB::transaction(function () use ($document, $attachment, $again, $readings, $letters): void {
                $attachment->forceFill(self::asStored($again['extraction'], $again['flags']))->save();
                $readings->record($document, self::readingOf($attachment, $again['text']), User::query()->find($this->askedBy));
                // What a letter asks for and by when may be legible now that it was not.
                $letters->readingArrived($document);
            });
        });
    }

    /** Somebody was told that the file is being read again. Its history says that it was not. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runUpkeepOf($this->legalEntityId, function (): void {
            $document = LegalDocument::query()->find($this->documentId);

            if ($document instanceof LegalDocument) {
                app(AuditLogger::class)->log('legal.document.reading_cut_off', $document, [], [
                    'legal_entity_id' => $this->legalEntityId,
                ], User::query()->find($this->askedBy));
            }
        });
    }

    /** What the pipeline read, in the terms the legal module keeps it in. */
    public static function readingOf(AiAttachment $attachment, ?string $text = null): DocumentText
    {
        $summary = (array) ($attachment->summary ?? []);
        $recognised = ($summary['recognition']['available'] ?? false) === true ? $summary['recognition'] : [];

        return new DocumentText(
            state: (string) $attachment->state,
            sourceSha256: (string) $attachment->sha256,
            text: $text ?? $attachment->text,
            failure: $attachment->failure,
            reader: $summary['reader']['name'] ?? null,
            readerVersion: $summary['reader']['version'] ?? null,
            recogniser: $recognised['engine'] ?? null,
            recogniserVersion: $recognised['version'] ?? null,
            pages: $attachment->pages,
            paged: (bool) ($summary['paged'] ?? false),
            truncated: (bool) $attachment->truncated,
            flags: array_values(array_filter((array) ($attachment->flags ?? []), is_string(...))),
        );
    }

    /**
     * How the latest reading ended, on the file's own row, which is what its state is shown from.
     *
     * @param  list<string>  $flags
     * @return array<string, mixed>
     */
    private static function asStored(Extraction $extraction, array $flags): array
    {
        return [
            'state' => $extraction->state,
            'failure' => $extraction->failure,
            'pages' => $extraction->pages,
            'rows' => $extraction->rows,
            'columns' => $extraction->columns,
            'sheets' => $extraction->sheets,
            'truncated' => $extraction->truncated,
            'summary' => $extraction->summary === [] ? null : $extraction->summary,
            'flags' => $flags === [] ? null : $flags,
        ];
    }
}
