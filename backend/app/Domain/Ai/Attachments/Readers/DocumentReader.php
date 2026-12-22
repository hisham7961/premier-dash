<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Attachments\Reader;
use App\Models\AiAttachment;
use Throwable;
use ZipArchive;

/**
 * Word documents: `.docx`, read as the text in their paragraphs.
 *
 * A `.docx` is a zip of XML. The text lives in `word/document.xml` as `<w:t>` nodes inside
 * `<w:p>` paragraphs, and that is the whole of what this reader touches. It does not read
 * `word/vbaProject.bin` — a `.docx` cannot legally contain one, and `.docm`, which can, is
 * refused at the type gate. It does not follow a relationship, fetch an external image,
 * resolve a field code, or expand an embedded object. There is no code path here that could.
 *
 * Parsed with XMLReader in streaming mode and with entity substitution left off, because the
 * other way to attack an XML format is not with code but with a billion-laughs entity or an
 * external entity pointing at a local file. Neither is possible against a reader that never
 * resolves one.
 */
final class DocumentReader implements Reader
{
    private const MAIN = 'word/document.xml';

    /** Uncompressed-to-compressed ratio past which this is not a document. */
    private const MAX_EXPANSION = 200;

    public function kind(): string
    {
        return Kinds::DOCUMENT;
    }

    public function version(): string
    {
        return '1';
    }

    public function read(string $path, string $extension): Extraction
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return Extraction::unread(AiAttachment::FAILED, 'not_a_document');
        }

        try {
            $entry = $zip->statName(self::MAIN);

            if ($entry === false) {
                // A zip that is not a Word document. Named rather than guessed at: the reader
                // uploaded something with a `.docx` extension and deserves to know it is not.
                return Extraction::unread(AiAttachment::UNSUPPORTED, 'not_a_document');
            }

            $compressed = max((int) $entry['comp_size'], 1);

            if ((int) $entry['size'] / $compressed > self::MAX_EXPANSION) {
                return Extraction::unread(AiAttachment::FAILED, 'suspicious_archive');
            }

            $xml = $zip->getFromName(self::MAIN, Limits::storedCharacters() * 16);
        } finally {
            $zip->close();
        }

        if (! is_string($xml) || $xml === '') {
            return Extraction::unread(AiAttachment::EMPTY, 'no_content');
        }

        try {
            [$paragraphs, $truncated] = $this->paragraphs($xml);
        } catch (Throwable $e) {
            return Extraction::unread(AiAttachment::FAILED, 'parse_failed', ['error' => class_basename($e)]);
        }

        if ($paragraphs === []) {
            return Extraction::unread(AiAttachment::EMPTY, 'no_content');
        }

        [$text, $capped] = Text::cap(implode("\n", $paragraphs), Limits::storedCharacters());

        if (! Text::looksLikeText($text)) {
            return Extraction::unread(AiAttachment::UNREADABLE_TEXT, 'not_text');
        }

        return Extraction::read(
            text: Text::normalise($text),
            summary: ['format' => $extension, 'paragraphs' => count($paragraphs)],
            rows: count($paragraphs),
            truncated: $truncated || $capped,
        );
    }

    /**
     * Walk the text nodes, paragraph by paragraph.
     *
     * Table cells come out as paragraphs too, which is right for reading: a Word table of
     * figures read as a run of lines is far more useful than the same figures run together,
     * and reconstructing the grid would mean deciding what a merged cell means.
     *
     * @return array{0: list<string>, 1: bool}
     */
    private function paragraphs(string $xml): array
    {
        $reader = new \XMLReader;

        // No network, and — by their absence — no DTD loading and no entity substitution.
        // Those three are what turn an XML parser into a file-reading primitive: a document
        // declaring an external entity pointing at `/etc/passwd` gets nothing here, because
        // nothing resolves one.
        $opened = $reader->XML($xml, null, LIBXML_NONET);

        if (! $opened) {
            return [[], false];
        }

        $paragraphs = [];
        $current = '';
        $truncated = false;

        try {
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::ELEMENT) {
                    // A tab or a break inside a run is a space; without this, "Total:<tab>120"
                    // reads as "Total:120".
                    if ($reader->localName === 'tab' || $reader->localName === 'br') {
                        $current .= ' ';
                    }

                    if ($reader->localName === 't') {
                        $current .= (string) $reader->readString();
                    }
                }

                if ($reader->nodeType === \XMLReader::END_ELEMENT && $reader->localName === 'p') {
                    $line = trim(preg_replace('/\s+/u', ' ', $current) ?? $current);
                    $current = '';

                    if ($line !== '') {
                        $paragraphs[] = $line;
                    }

                    if (count($paragraphs) >= Limits::rows()) {
                        $truncated = true;

                        break;
                    }
                }
            }
        } finally {
            $reader->close();
        }

        return [$paragraphs, $truncated];
    }
}
