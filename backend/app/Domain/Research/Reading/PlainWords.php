<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

/** What arrived, as UTF-8, or null where nobody says in which letters it is written. */
final class PlainWords
{
    public static function of(string $bytes, string $contentType): ?string
    {
        $read = self::read($bytes, $contentType);

        // What the page still says of its letters is no longer so, and a parser would believe it.
        return $read === null ? null : (string) preg_replace('/(<meta\b[^>]{0,200}\bcharset\s*=\s*["\']?\s*)[a-z0-9_:-]+/i', '$1utf-8', $read);
    }

    private static function read(string $bytes, string $contentType): ?string
    {
        $bytes = (string) preg_replace('/^\xEF\xBB\xBF/', '', $bytes);

        if (mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }

        $said = preg_match('/charset\s*=\s*["\']?\s*([a-z0-9_:-]+)/i', $contentType, $found) === 1
            || preg_match('/(?:charset|encoding)\s*=\s*["\']?\s*([a-z0-9_:-]+)/i', substr($bytes, 0, 4_096), $found) === 1 ? $found[1] : null;

        // A page that says UTF-8 and has a few broken letters is a page with a few broken letters.
        if ($said !== null && strcasecmp($said, 'utf-8') === 0) {
            $read = mb_scrub($bytes, 'UTF-8');

            return substr_count($read, '?') - substr_count($bytes, '?') > strlen($bytes) / 100 ? null : $read;
        }

        $read = $said === null ? false : @iconv($said, 'UTF-8', $bytes);

        return $read === false ? null : $read;
    }

    /** A short text of somebody else's, fit to be kept: no markup, no marks nobody sees, one line. */
    public static function line(mixed $said, int $length): ?string
    {
        if (! is_scalar($said) || is_bool($said)) {
            return null;
        }

        $said = mb_scrub((string) $said, 'UTF-8');
        $said = html_entity_decode(strip_tags((string) preg_replace('/<[^<>]*>/', ' ', $said)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Marks of direction, joiners of nothing and letters that are drawn as nothing can hide words in words.
        $said = (string) preg_replace('/[\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}\x{00AD}\x{E0000}-\x{E007F}]/u', '', $said);
        $said = trim((string) preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $said));

        return $said === '' ? null : mb_substr($said, 0, $length);
    }
}
