<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

/**
 * Finds what looks like a real key, a password or a right in an example or a description somebody puts in. What is found
 * is refused and kept nowhere, and only the place of it is told: an invented one says so in its own words.
 */
final class LooksLikeAKey
{
    /** How keys of known providers begin, and what is a right by its form. */
    private const FORMS = '~(?:\b(?:sk|pk|rk)_(?:live|test)_[A-Za-z0-9]{10,}|\bsk-[A-Za-z0-9_-]{16,}|\bAKIA[0-9A-Z]{16}\b|\bAIza[0-9A-Za-z_-]{30,}|\bya29\.[0-9A-Za-z_-]{20,}|\bgh[pousr]_[A-Za-z0-9]{30,}|\bgithub_pat_[A-Za-z0-9_]{30,}|\bxox[abprs]-[A-Za-z0-9-]{10,}|\bshp(?:at|ca|pa|ss)_[A-Fa-f0-9]{20,}|\bwhsec_[A-Za-z0-9]{16,}|\bEAA[A-Za-z0-9]{40,}|\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}|-----BEGIN [A-Z ]*PRIVATE KEY|\b(?:Bearer|Basic)\s+[A-Za-z0-9._~+/=-]{16,}|https?://[^/\s:@]+:[^@\s/]+@)~';

    /** Names under which a right stands. A mark for the next page is called a token too and is none. */
    private const NAMES = '~(?:^|_)(?:password|passwd|pwd|secret|client_secret|api_?key|access_?key|private_?key|access_?token|refresh_?token|id_?token|auth_?token|bearer_?token|authorization|cookie|session_?id)$~';

    /** An invented value says so: whoever writes an example has to be able to show where a key would stand. */
    private const INVENTED = '~^(?:$|[<{\[(].*[>}\])]$|(?:your|my|the)[ _-]|\*+$|x{3,}$|\.{3}$)|invented|example|sample|dummy|placeholder|changeme|redacted|string|null~i';

    /** What a manifest says of a right without holding it: what it is called, where it stands and how long it lasts. */
    private const SPEAKS_OF_ONE = ['name', 'before', 'path', 'field', 'rows', 'kind', 'by', 'as', 'gives', 'rotates', 'client', 'says', 'names', 'map', 'with', 'must'];

    /** The place of the first one, or null. */
    public static function in(mixed $told, string $at = '', int $depth = 0): ?string
    {
        if (is_string($told)) {
            return preg_match(self::FORMS, $told) === 1 || ($at !== '' && self::isNamedSo($at) && ! self::isInvented($told)) ? self::shown($at) : null;
        }

        if (! is_array($told) || $depth > 40) {
            return null;
        }

        foreach ($told as $name => $one) {
            $speaksOfOne = is_string($name) && in_array($name, self::SPEAKS_OF_ONE, true);
            $found = $speaksOfOne && is_string($one) ? (preg_match(self::FORMS, $one) === 1 ? self::shown("{$at}.{$name}") : null) : self::in($one, ltrim("{$at}.{$name}", '.'), $depth + 1);

            if ($found !== null || (is_string($name) && preg_match(self::FORMS, $name) === 1)) {
                return $found ?? self::shown($at);
            }
        }

        return null;
    }

    /** The same for a text that is no JSON: a table, or a page of words. */
    public static function inText(string $text): bool
    {
        return preg_match(self::FORMS, $text) === 1
            || (preg_match_all('~["\']?([A-Za-z][A-Za-z0-9_-]{2,40})["\']?\s*[:=]\s*["\']([^"\'\s]{8,})["\']~', $text, $found, PREG_SET_ORDER) > 0
                && array_any($found, static fn (array $one): bool => self::isNamedSo($one[1]) && ! self::isInvented($one[2])));
    }

    private static function isNamedSo(string $at): bool
    {
        $last = (string) array_last(explode('.', $at));

        return preg_match(self::NAMES, strtolower((string) preg_replace(['/([a-z0-9])([A-Z])/', '/[^A-Za-z0-9]+/'], ['$1_$2', '_'], $last))) === 1;
    }

    private static function isInvented(string $value): bool
    {
        // What a manifest puts in by itself, and a word too short to be a key.
        return strlen($value) < 8 || preg_match(self::INVENTED, $value) === 1 || preg_match('/^\{[a-z_:]+\}$/D', $value) === 1;
    }

    private static function shown(string $at): string
    {
        return mb_substr((string) preg_replace('/[^A-Za-z0-9_.\-]/', '', $at), 0, 80) ?: 'text';
    }
}
