<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Support\Redactor;

/**
 * What an error report may say about a business — V4-OPS.
 *
 * An exception message carries whatever was in scope when it was raised. On this platform that is
 * customer names, invoice numbers, commercial quantities, prices and the hostname of a production
 * Odoo — the exact list the owner has ruled out of anything leaving the system or appearing in a
 * public place. A monitoring integration that forwards messages verbatim would carry all of it out
 * on the first database timeout.
 *
 * So nothing is forwarded as written. The message is normalised before it is grouped and before it
 * is sent, and the same normalisation does double duty: it makes a fault that mentions invoice
 * `INV/2099/00017` group with the same fault mentioning `INV/2099/00018`, which is what makes a
 * group a group.
 *
 * ## It scrubs patterns, not a blocklist
 *
 * A blocklist of real customer names would mean putting real customer names in a PUBLIC repository
 * to protect them, which is the problem rather than the solution. These are shapes: a long digit
 * run, a money-looking decimal, an email, a hostname, a document reference. A shape catches the
 * name it has never seen, which is the only kind that matters.
 *
 * ## Over-scrubbing is the safe direction
 *
 * A number that was not sensitive and got redacted costs a developer one extra question. A customer
 * name that was sensitive and got through cannot be recalled from somebody else's service. Where
 * the two trade off, this errs toward the redaction — and keeps the fault's SHAPE readable so the
 * report is still worth having: `Query failed: no row in table [REDACTED_ID]` still says what broke.
 */
final class ErrorScrubber
{
    /** What replaces a redacted run, chosen to be obvious in a trace rather than invisible. */
    private const MARK = '[redacted]';

    /**
     * Suffixes that look like a hostname and are not one.
     *
     * `KpiService.php` and `main.dart` have the same shape as `erp.example.com`, and a scrubber
     * that could not tell them apart would redact the file names in its own traces. A fixed
     * vocabulary is sound here in a way it is not for hostnames: this codebase knows every
     * extension it writes, and does not know every suffix the owner's hosts sit at.
     */
    private const FILE_EXTENSIONS = [
        'php', 'js', 'mjs', 'cjs', 'ts', 'tsx', 'jsx', 'vue', 'dart', 'json', 'html', 'htm',
        'css', 'scss', 'md', 'yml', 'yaml', 'lock', 'sql', 'log', 'txt', 'xml', 'csv', 'env',
        'png', 'jpg', 'jpeg', 'svg', 'gif', 'webp', 'pdf', 'xlsx', 'docx', 'zip', 'sh', 'py',
        'kt', 'swift', 'java', 'go', 'rs', 'rb', 'conf', 'ini', 'toml', 'blade', 'twig', 'stub',
    ];

    /**
     * Scrub one line of text for grouping and for forwarding.
     *
     * Order matters: the most specific patterns run first, because a money figure inside an email
     * inside a URL should be caught as the URL rather than torn into three marks.
     */
    public function text(string $raw, bool $scrubMoney = true, bool $scrubHostnames = true): string
    {
        // Credentials, and what a database quotes of a row, as everywhere a fault is kept.
        $out = Redactor::string($raw);

        // An address, before anything that would eat its digits or its dots.
        $out = (string) preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/u', self::MARK, $out);

        if ($scrubHostnames) {
            /*
             * A URL and a bare hostname both. The owner's own Odoo host is a business identifier
             * they have asked to keep out of public places, and a stack trace naming it in a
             * connection error is exactly how it gets out.
             */
            $out = (string) preg_replace('#\bhttps?://[^\s\'"<>)]+#iu', self::MARK, $out);
            /*
             * A bare hostname, matched STRUCTURALLY rather than against a list of top-level
             * domains. An enumerated list is always incomplete — the owner's production host could
             * be at any suffix, and the one it is at is the one that would get through. So: two or
             * more dotted labels ending in a letters-only suffix.
             *
             * The exclusion is file extensions, because `KpiService.php` and `main.dart` have the
             * same shape as a hostname and a trace that redacted its own file names would be a
             * trace nobody could read. Erring this way is safe in the one direction that matters:
             * a file extension is a fixed vocabulary this codebase knows, while a hostname is not.
             */
            $out = (string) preg_replace_callback(
                '/\b(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+([a-z]{2,24})\b/iu',
                static fn (array $m): string => in_array(mb_strtolower($m[1]), self::FILE_EXTENSIONS, true)
                    ? $m[0]
                    : self::MARK,
                $out,
            );
        }

        /*
         * A document reference: two or more segments separated by slashes where at least one is a
         * digit run. Catches `INV/2099/00017`, `BILL/2026/0012`, `WH/OUT/00031` without needing to
         * know any of those prefixes — a platform mirroring somebody else's ERP cannot enumerate
         * the reference formats it will meet.
         */
        $out = (string) preg_replace('#\b[A-Z][A-Z0-9]*(?:/[A-Z0-9]+){1,4}\b#u', self::MARK, $out);

        if ($scrubMoney) {
            /*
             * A money-looking decimal: grouped thousands, or three decimal places, which is what
             * KWD, BHD and OMR use. Checked before the bare digit run below so a figure is not
             * half-eaten.
             */
            $out = (string) preg_replace('/\b\d{1,3}(?:,\d{3})+(?:\.\d+)?\b/u', self::MARK, $out);
            $out = (string) preg_replace('/\b\d+\.\d{2,}\b/u', self::MARK, $out);
        }

        /*
         * A long digit run: an id, a phone number, a civil id, an account number. Four or more,
         * because two and three digit numbers are overwhelmingly counts, status codes and years —
         * and a trace that redacted "404" would be a trace nobody could read.
         */
        $out = (string) preg_replace('/\b\d{4,}\b/u', self::MARK, $out);

        // A quoted run of letters is very often a name. Only inside quotes, because unquoted prose
        // is the message itself and redacting it would leave nothing to read.
        $out = (string) preg_replace('/([\'"])(?:[^\'"\\\\]{3,}?)\1/u', '$1'.self::MARK.'$1', $out);

        return trim($out);
    }

    /**
     * The stack trace, cut to this application's own frames.
     *
     * Vendor frames are dropped rather than scrubbed: forty frames of framework internals are forty
     * chances for a bound parameter to appear in an argument list, and they tell a reader nothing
     * the application's own frames do not. What is kept is the file, the line and the function —
     * never the arguments, which are the values themselves.
     *
     * @param  list<array<string, mixed>>  $frames
     * @return list<string>
     */
    public function trace(array $frames, int $keep = 20): array
    {
        $out = [];

        foreach ($frames as $frame) {
            $file = is_string($frame['file'] ?? null) ? $frame['file'] : null;

            if ($file === null || str_contains($file, '/vendor/')) {
                continue;
            }

            // Relative to the application root, so a deploy path does not travel and two machines'
            // traces for one fault are the same string.
            $relative = str_replace(base_path().'/', '', $file);
            $line = is_int($frame['line'] ?? null) ? $frame['line'] : 0;
            $function = is_string($frame['function'] ?? null) ? $frame['function'] : '';
            $class = is_string($frame['class'] ?? null) ? $frame['class'] : '';

            $out[] = trim($relative.':'.$line.' '.($class !== '' ? $class.'::' : '').$function);

            if (count($out) >= $keep) {
                break;
            }
        }

        return $out;
    }

    /**
     * The first frame of the application's own code, which is what a fingerprint is built on.
     *
     * The top frame overall is usually a framework internal shared by a hundred different faults;
     * the first application frame is the line somebody can actually go and read.
     *
     * @param  list<array<string, mixed>>  $frames
     */
    public function topApplicationFrame(array $frames): ?string
    {
        return $this->trace($frames, 1)[0] ?? null;
    }

    /**
     * The fingerprint that groups occurrences into one fault.
     *
     * Built from the class, the SCRUBBED message and the top application frame. The scrubbed message
     * is the load-bearing part: `no row in table orders for id 4821` and `... for id 5190` are one
     * fault, and grouping on the raw message would file them as two.
     */
    public function fingerprint(string $surface, string $kind, string $message, ?string $topFrame): string
    {
        return hash('sha256', implode('|', [
            $surface,
            $kind,
            $this->text($message),
            $topFrame ?? '',
        ]));
    }

    /**
     * An arbitrary payload, scrubbed key by key.
     *
     * Keys whose NAME says what they hold are dropped whole rather than scrubbed, because a value
     * under `password` or `api_key` is one where a partial redaction is still a leak — a scrubber
     * that turned a token into its first four characters would have published four characters of a
     * token.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    public function payload(array $payload, bool $scrubMoney = true, bool $scrubHostnames = true, int $depth = 0): array
    {
        if ($depth > 6) {
            return ['[too_deep]' => true];
        }

        $out = [];

        foreach ($payload as $key => $value) {
            if ($this->keyNamesASecret((string) $key)) {
                $out[$key] = self::MARK;

                continue;
            }

            $out[$key] = match (true) {
                is_array($value) => $this->payload($value, $scrubMoney, $scrubHostnames, $depth + 1),
                is_string($value) => $this->text($value, $scrubMoney, $scrubHostnames),
                is_bool($value), is_int($value), is_float($value), $value === null => $value,
                default => '['.get_debug_type($value).']',
            };
        }

        return $out;
    }

    /**
     * Whether a key's own name says it holds something that must not travel.
     *
     * Matched on the name rather than the value, because the value of a token looks like any other
     * string and the name is the only reliable signal available before it is too late.
     */
    private function keyNamesASecret(string $key): bool
    {
        $needle = mb_strtolower($key);

        foreach ([
            'password', 'secret', 'token', 'api_key', 'apikey', 'authorization', 'auth',
            'credential', 'private_key', 'cookie', 'session', 'csrf', 'signature', 'dsn',
        ] as $word) {
            if (str_contains($needle, $word)) {
                return true;
            }
        }

        return false;
    }
}
