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
    private const FORMS = '#(?:\b(?:sk|pk|rk)_(?:live|test)_[A-Za-z0-9]{10,}|\bsk-[A-Za-z0-9_-]{16,}|\bAKIA[0-9A-Z]{16}\b|\bAIza[0-9A-Za-z_-]{30,}|\bya29\.[0-9A-Za-z_-]{20,}|\bgh[pousr]_[A-Za-z0-9]{30,}|\bgithub_pat_[A-Za-z0-9_]{30,}|\bxox[abprs]-[A-Za-z0-9-]{10,}|\bshp(?:at|ca|pa|ss)_[A-Fa-f0-9]{20,}|\bwhsec_[A-Za-z0-9]{16,}|\bEAA[A-Za-z0-9]{40,}|\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}|-----BEGIN [A-Z ]*PRIVATE KEY|\b(?:Bearer|Basic)\s+[A-Za-z0-9._~+/=-]{16,}|https?://[^/\s:@]+:[^@\s/]+@)#';

    /** Names under which a right stands. A mark for the next page is called a token too and is none. */
    private const NAMES = '~(?:^|_)(?:password|passwd|pwd|secret|client_secret|api_?key|access_?key|private_?key|access_?token|refresh_?token|id_?token|auth_?token|bearer_?token|authorization|cookie|session_?id)$~';

    /** Under these a manifest says what goes along with a question. */
    private const WHAT_IS_ASKED = ['path', 'query', 'body', 'headers', 'also'];

    /** How the name of a word or a header ends that carries a right. */
    private const ENDS_AS_ONE = '~(?:^|_)(?:token|key|apikey|auth|authorization|sig|signature|hmac|pass|passwd|password|pwd|secret|credentials?|bearer)$~';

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

    /**
     * A right written into a question of a manifest as something that always stands there: under a name that ends in a
     * word for one, or as a row of letters and digits nobody would choose as a word. The place of the first, or null.
     */
    public static function inQuestions(mixed $told, string $at = '', bool $isAsked = false): ?string
    {
        if (is_array($told)) {
            foreach ($told as $name => $one) {
                $found = self::inQuestions($one, ltrim("{$at}.{$name}", '.'), $isAsked || in_array($name, self::WHAT_IS_ASKED, true));

                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        }

        if (! $isAsked || (! is_string($told) && ! is_int($told) && ! is_float($told))) {
            return null;
        }

        $value = trim((string) $told);
        $name = strtolower(self::apart((string) array_last(explode('.', $at))));
        // A page mark is called a token as well: what stands there is a blank and is filled in with each question.
        $isUnderOne = preg_match(self::ENDS_AS_ONE, $name) === 1 && ! self::isInvented($value) && preg_match('/^(?:[a-z]+(?:[_.-][a-z]+)+|[^{}]{0,12}\{[a-z][a-z0-9_:]*\})$/D', $value) !== 1;

        return $isUnderOne || self::isARow($value) ? self::shown($at) : null;
    }

    /** Sixteen or more letters and digits without a sign between them, changing from one to the other again and again. */
    private static function isARow(string $value): bool
    {
        foreach (preg_match_all('/[A-Za-z0-9]{16,}/', $value, $found) > 0 ? $found[0] : [] as $one) {
            $turns = preg_match_all('/[A-Za-z](?=\d)|\d(?=[A-Za-z])/', $one);

            // Inside a longer text a name such as `shippingAddress1Line2` turns now and then as well.
            if ($turns >= ($one === $value ? 2 : 4) && preg_match('/^\d{8}T\d{6}Z$/D', $one) !== 1) {
                return true;
            }
        }

        return false;
    }

    private static function apart(string $name): string
    {
        return (string) preg_replace(['/([a-z0-9])([A-Z])/', '/[^A-Za-z0-9]+/'], ['$1_$2', '_'], $name);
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

        return preg_match(self::NAMES, strtolower(self::apart($last))) === 1;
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
