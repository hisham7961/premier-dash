<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * Strips credentials from anything that might reach a log, an exception context,
 * a sync_errors row or an API response.
 *
 * Nothing anywhere may log a raw array or header map without passing it through here
 * first. It lives outside the Odoo module because the audit log and the sync engine need
 * it too, and a secret-redacting helper that only one layer may reach is a secret waiting
 * to be written somewhere else in full.
 */
final class Redactor
{
    private const SENSITIVE_KEYS = [
        'authorization', 'api_key', 'apikey', 'api-key', 'x-api-key',
        'password', 'secret', 'token', 'access_token', 'refresh_token',
        'two_factor_secret', 'api_key_encrypted', 'cookie', 'set-cookie',
        'x-odoo-database', 'session_id', 'spoken_number', 'spoken_hash',
    ];

    /**
     * Keys whose value is a checksum of content, not a credential.
     *
     * {@see self::string()}'s long-hex rule masks any run of 32 or more hex characters, because an
     * opaque blob in an error body is usually a key somebody pasted. A checksum is the opposite
     * kind of thing: it is what says *which* text an act was about, and an audit trail that answers
     * that question with `[redacted]` cannot answer it at all — which is the one question V4 §30's
     * trail exists for, and the one §4's digest-bound approvals are recorded against.
     *
     * So these keys pass through — but only when the value is a hex digest and nothing else, so
     * that naming a field `payload_digest` cannot be used to carry a token past the mask. A bearer
     * token, an `sk-` key and a password are none of them a bare run of lowercase hex.
     *
     * The sensitive-key check below runs first, so a key that somehow appeared in both lists would
     * still be masked.
     */
    private const DIGEST_KEYS = [
        'content_digest', 'normalised_digest', 'payload_digest', 'prompt_digest',
        'tool_schema_digest', 'answer_digest', 'subject_version', 'version_digest',
        // What somebody had in front of them as they decided, beside what it was by then.
        'seen_digest',
        // Which file, which reading of it, and which value somebody confirmed.
        'sha256', 'source_sha256', 'text_sha256', 'reading_sha256', 'value_sha256', 'body_sha256', 'file_sha256', 'file_digest', 'copy_sha256',
        // Which wording of a rule, which answers it was given, and which evidence or figures an act rests on.
        'expression_digest', 'inputs_digest', 'reason_digest', 'evidence_digest', 'closure_evidence_digest',
        'finding_digest', 'figures_digest', 'source_fingerprint',
        // Which version an adviser was asked about or answered, and which one whoever decided had read.
        'version_sha256', 'seen_digest',
    ];

    /** md5 through sha512, lowercase, and nothing either side of it. */
    private const DIGEST_SHAPE = '/^[a-f0-9]{32,128}$/';

    private const MASK = '[redacted]';

    public static function array(array $data, int $depth = 0): array
    {
        if ($depth > 8) {
            return ['[truncated]'];
        }

        $out = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $out[$key] = self::MASK;

                continue;
            }

            if (is_string($key) && is_string($value)
                && in_array(strtolower($key), self::DIGEST_KEYS, true)
                && preg_match(self::DIGEST_SHAPE, $value) === 1) {
                $out[$key] = $value;

                continue;
            }

            $out[$key] = match (true) {
                is_array($value) => self::array($value, $depth + 1),
                is_string($value) => self::string($value),
                default => $value,
            };
        }

        return $out;
    }

    /**
     * Catches secrets that appear inside free text (error bodies, stack traces).
     */
    public static function string(string $value): string
    {
        $patterns = [
            '/\bBearer\s+[A-Za-z0-9._\-]{8,}/i' => 'Bearer '.self::MASK,
            // Gateway and provider keys in the `sk-…` shape. A gateway quotes the key it
            // rejected back in its own error body, and that body ends up in a log line.
            '/\bsk-[A-Za-z0-9._\-]{8,}/i' => self::MASK,
            '/\b[a-f0-9]{32,}\b/i' => self::MASK,            // long hex blobs
            '/(["\']?(?:api[_-]?key|password|secret|token)["\']?\s*[:=]\s*)["\']?[^\s"\',}]{6,}/i' => '$1'.self::MASK,
            '/https?:\/\/[^\/\s:]+:[^@\s]+@/i' => 'https://'.self::MASK.'@',
            // A value the database could not read, quoted in what it says about it.
            '/((?:invalid input (?:syntax|value) for|field value out of range)[^":\n]*:\s*)"[^"\n]*"/i' => '$1"'.self::MASK.'"',
            '/\bvalue "[^"\n]*" is out of range/i' => 'value "'.self::MASK.'" is out of range',
            '/\bCONTEXT:\s+JSON data, line \d+:[^\n]*/' => 'CONTEXT:  JSON data '.self::MASK,
        ];

        return self::withoutTheRow((string) preg_replace(array_keys($patterns), array_values($patterns), $value));
    }

    /**
     * What a database says of a row it refused, without the row.
     *
     * "Key (name)=(…) already exists" and "Failing row contains (…)" repeat what somebody had entered,
     * and end up where the record's own readers are not. The columns stay, and so does which process
     * waited for which. It ends where the next heading begins, or the words of the framework behind it,
     * or the place in the code it is printed with.
     */
    private static function withoutTheRow(string $value): string
    {
        return (string) preg_replace_callback(
            '/\bDETAIL:(\s++)(?!Process \d)(.*?)(?=\s+(?:HINT:|CONTEXT:|\(Connection:|(?:in|at) \/\S+:\d+)|\s*$)/s',
            static fn (array $said): string => 'DETAIL:'.$said[1].(preg_match('/^Key \(.+?\)=(?=\()/s', $said[2], $columns) === 1 ? $columns[0].'('.self::MASK.')' : self::MASK),
            $value,
        );
    }
}
