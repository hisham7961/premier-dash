<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Attachments\Reader;
use App\Domain\Ai\Attachments\Recognition\NoTextRecognition;
use App\Domain\Ai\Attachments\Recognition\TextRecognition;
use App\Models\AiAttachment;

/**
 * A photograph or a scan of a page.
 *
 * Reads nothing itself: the words come from the text recognition engine, if one is connected. Where
 * none is, or where it found nothing, the file ends at `no_text_layer` with the reason, and the two
 * reasons are different: nobody tried, or somebody tried and there was nothing.
 */
final class ImageReader implements Reader
{
    public function __construct(private readonly TextRecognition $recognition = new NoTextRecognition) {}

    public function kind(): string
    {
        return Kinds::IMAGE;
    }

    public function version(): string
    {
        return '1';
    }

    public function read(string $path, string $extension): Extraction
    {
        $size = @getimagesize($path);

        $summary = [
            'format' => 'image',
            'width' => is_array($size) ? (int) $size[0] : null,
            'height' => is_array($size) ? (int) $size[1] : null,
        ];

        return self::recognise($this->recognition, $path, $extension, $summary, 1)
            ?? Extraction::unread(
                AiAttachment::NO_TEXT_LAYER,
                $this->recognition->available() ? 'nothing_recognised' : 'no_text_recognition',
                [...$summary, 'recognition' => self::identity($this->recognition)],
                pages: 1,
            );
    }

    /**
     * Ask the engine for the pages of this file, or null where it gave none.
     *
     * Shared with the PDF reader, whose scanned pages are the same problem: one place turns a
     * recognised page into an extraction, so both record the same engine in the same way.
     *
     * @param  array<string, mixed>  $summary
     */
    public static function recognise(
        TextRecognition $recognition,
        string $path,
        string $extension,
        array $summary,
        int $pages,
    ): ?Extraction {
        if (! $recognition->available()) {
            return null;
        }

        $found = array_map(static fn (string $page): string => Text::normalise($page), $recognition->pages($path, $extension));

        if (trim(implode('', $found)) === '') {
            return null;
        }

        [$text, $truncated] = Text::cap(implode("\f", $found), Limits::storedCharacters());

        return Extraction::read(
            text: $text,
            summary: [...$summary, 'paged' => true, 'recognition' => self::identity($recognition)],
            pages: max($pages, count($found)),
            truncated: $truncated,
        );
    }

    /** @return array{available: bool, engine: string, version: ?string} */
    public static function identity(TextRecognition $recognition): array
    {
        return [
            'available' => $recognition->available(),
            'engine' => $recognition->engine(),
            'version' => $recognition->version(),
        ];
    }
}
