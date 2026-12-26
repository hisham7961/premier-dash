<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Support\CharacterSet;

/** A text as somebody saved it, written over into the letters every reader here knows. */
final class LettersOfAFile
{
    /** What an XML file says it is written in, as far as such files are read. */
    private const DECLARED = [
        'utf-8' => CharacterSet::UTF_8, 'us-ascii' => CharacterSet::UTF_8, 'ascii' => CharacterSet::UTF_8, 'windows-1256' => CharacterSet::WINDOWS_ARABIC, 'iso-8859-6' => CharacterSet::ISO_ARABIC,
        'windows-1252' => CharacterSet::WINDOWS_WESTERN, 'iso-8859-1' => CharacterSet::ISO_WESTERN,
    ];

    /**
     * Which letters it is written in: as a person said, as the file says of itself, or by its bytes. Null for no text.
     *
     * @throws FileRefused
     */
    public static function of(string $path, ?string $told = null): ?string
    {
        if ($told !== null && in_array($told, CharacterSet::READ, true)) {
            return $told;
        }

        $seen = CharacterSet::recognise($path);

        if ($seen !== CharacterSet::WINDOWS_ARABIC && $seen !== CharacterSet::UTF_8) {
            return $seen;
        }

        $head = (string) file_get_contents($path, false, null, 0, 2048);

        if (preg_match('/^\s*<\?xml[^>]*?encoding\s*=\s*["\']([^"\']+)/i', $head, $says) === 1) {
            $named = strtolower($says[1]);

            // Two bytes to a letter would have shown in the bytes.
            return self::DECLARED[$named] ?? throw new FileRefused(FileRefused::LETTERS);
        }

        if ($seen === CharacterSet::WINDOWS_ARABIC && preg_match('/^\s*OFXHEADER\s*:/i', $head) === 1 && preg_match('/^\s*CHARSET\s*:\s*(\S+)/mi', $head, $says) === 1) {
            return match (strtolower($says[1])) {
                '1252', 'windows-1252' => CharacterSet::WINDOWS_WESTERN,
                '1256', 'windows-1256' => CharacterSet::WINDOWS_ARABIC,
                'iso-8859-1' => CharacterSet::ISO_WESTERN,
                default => $seen,
            };
        }

        return $seen;
    }

    /** @throws FileRefused */
    public static function writeOver(string $path, string $into, string $letters): void
    {
        if (! CharacterSet::rewrite($path, $into, $letters) || ($letters === CharacterSet::UTF_8 && CharacterSet::recognise($into) !== CharacterSet::UTF_8)) {
            throw new FileRefused(FileRefused::LETTERS);
        }
    }
}
