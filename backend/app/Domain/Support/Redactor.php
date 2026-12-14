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
        'x-odoo-database', 'session_id',
    ];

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
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $value);
    }
}
