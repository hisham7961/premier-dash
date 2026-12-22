<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Attachments\Reader;
use App\Models\AiAttachment;

/**
 * Plain text, Markdown and JSON.
 *
 * The only reader with nothing to parse, and still two things to check. The bytes have to be
 * text — a file full of nulls called `.txt` is not text, and quoting it to a model wastes a
 * paid call on noise. And JSON has to parse, because a `.json` that does not is a `.txt` with
 * the wrong name and should be described as what it is rather than as structured data.
 *
 * Markdown is read as the characters it contains. Nothing is rendered, no link is followed,
 * no image is fetched: a Markdown file is a text file with punctuation conventions.
 */
final class TextReader implements Reader
{
    public function kind(): string
    {
        return Kinds::TEXT;
    }

    public function version(): string
    {
        return '1';
    }

    public function read(string $path, string $extension): Extraction
    {
        $raw = file_get_contents($path, false, null, 0, Limits::storedCharacters() * 4);

        if ($raw === false) {
            return Extraction::unread(AiAttachment::FAILED, 'unreadable');
        }

        $text = Text::clean($raw);

        if ($text === null) {
            return Extraction::unread(AiAttachment::UNREADABLE_TEXT, 'not_text');
        }

        $summary = ['format' => $extension];

        if (mb_strtolower($extension) === 'json') {
            // Decoded only to find out whether it is valid, and to say how many top-level
            // entries it holds. The decoded structure is thrown away: what goes to a model is
            // the file's own characters, so nothing is re-serialised into a shape the reader
            // never wrote.
            try {
                $decoded = json_decode($text, true, 64, JSON_THROW_ON_ERROR);
                $summary['json'] = 'valid';
                $summary['entries'] = is_array($decoded) ? count($decoded) : 1;
            } catch (\JsonException) {
                $summary['json'] = 'invalid';
            }
        }

        [$kept, $truncated] = Text::cap($text, Limits::storedCharacters());

        return Extraction::read(
            text: $kept,
            summary: $summary,
            rows: substr_count($kept, "\n") + 1,
            truncated: $truncated,
        );
    }
}
