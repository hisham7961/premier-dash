<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use App\Domain\Ai\Attachments\Recognition\OnRecord;
use App\Domain\Ai\Attachments\Recognition\PicturesOfPages;
use App\Domain\Legal\Monitoring\ReadsSourceText;
use App\Domain\Legal\Monitoring\SourceReading;
use App\Domain\Support\Reading\HtmlText;
use App\Domain\Support\TemporaryFolder;
use App\Models\AiAttachment;
use App\Models\LegalSourceText;
use RuntimeException;

/**
 * The readers and the screen every uploaded file goes through, used on a published legal text.
 *
 * A gazette is as able to carry words aimed at an assistant as any other document, and it reaches
 * this platform without anybody having chosen it. So its text is defused before it is kept, and what
 * it tried is kept beside it for the person who reads it.
 */
final readonly class LegalTextReader implements ReadsSourceText
{
    public function __construct(private Attachments $attachments) {}

    public function read(string $bytes, ?string $contentType): SourceReading
    {
        if ($contentType === 'application/pdf' || str_starts_with($bytes, '%PDF-')) {
            return $this->readPdf($bytes);
        }

        if ($contentType === 'text/plain') {
            return $this->screen($bytes);
        }

        // Made safe the same way, because that is how it was kept.
        return $this->screen(HtmlText::of($bytes))->readBeforeAs(
            (string) $this->screen(HtmlText::withoutItsStyles($bytes))->words,
            (string) $this->screen(HtmlText::asReadBefore($bytes))->words,
        );
    }

    public function ofFile(AiAttachment $file): SourceReading
    {
        return $file->hasText()
            ? SourceReading::read((string) $file->text, $file->flags ?? [], (bool) $file->truncated, $file->pages, OnRecord::of($file)->unread())
            : SourceReading::unread(self::stateOf((string) $file->state), $file->pages);
    }

    public function screen(string $words): SourceReading
    {
        if (! mb_check_encoding($words, 'UTF-8')) {
            return SourceReading::unread(LegalSourceText::UNREADABLE);
        }

        [$safe, $defused] = Quoted::defuse($words);

        return SourceReading::read($safe, array_values(array_unique([...Quoted::scan($safe), ...$defused])));
    }

    private function readPdf(string $bytes): SourceReading
    {
        $read = TemporaryFolder::during(function (string $folder) use ($bytes): Extraction {
            if (file_put_contents($folder.'/source', $bytes) === false) {
                throw new RuntimeException('The document could not be written where its reader can open it.');
            }

            return $this->attachments->extract($folder.'/source', Kinds::PDF, 'pdf');
        });

        if (! $read->usable()) {
            return SourceReading::unread(self::stateOf($read->state), $read->pages);
        }

        $screened = $this->screen((string) $read->text);

        return $screened->words === null
            ? $screened
            : SourceReading::read($screened->words, $screened->flags, $read->truncated, $read->pages, $read->summary[PicturesOfPages::BARE] ?? []);
    }

    private static function stateOf(string $state): string
    {
        return match ($state) {
            AiAttachment::NO_TEXT_LAYER => LegalSourceText::NO_TEXT_LAYER,
            AiAttachment::UNREADABLE_TEXT => LegalSourceText::UNREADABLE,
            AiAttachment::EMPTY => LegalSourceText::EMPTY,
            AiAttachment::UNSUPPORTED => LegalSourceText::UNSUPPORTED,
            default => LegalSourceText::FAILED,
        };
    }
}
