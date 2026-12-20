<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Where every piece of the AI Core's configuration is read, and the only place.
 *
 * Settings for the AI live in the application's own table, not in the environment, because
 * the owner configures this from a screen rather than by editing a file on a server they do
 * not have a shell on. The gateway key is stored encrypted and marked secret, so a read
 * through the ordinary settings API returns a mask and only server-side code can ask for the
 * value itself.
 *
 * The brief is explicit that the AI must be **off until the owner turns it on**. That is why
 * `enabled` defaults to false and why nothing here infers that a configured gateway is a
 * working one: those are different facts and `AiGateway` keeps them apart.
 */
final class AiSettings
{
    /** The gateway's base URL, e.g. http://127.0.0.1:4000. */
    public const URL = 'ai.gateway_url';

    /** The gateway's virtual key. Secret: encrypted at rest, masked everywhere else. */
    public const KEY = 'ai.gateway_key';

    /** The owner's switch. False until they turn it on. */
    public const ENABLED = 'ai.enabled';

    /** Whether a connection check has passed, and against which configuration. */
    public const PROBE_OK = 'ai.probe_ok';

    public const PROBE_FINGERPRINT = 'ai.probe_fingerprint';

    public const PROBE_AT = 'ai.probe_at';

    /** Whether a real model has actually generated something, and against which configuration. */
    public const GENERATION_OK = 'ai.generation_ok';

    public const GENERATION_FINGERPRINT = 'ai.generation_fingerprint';

    public const GENERATION_AT = 'ai.generation_at';

    /**
     * Protected or approved. Protected is the default and the restrictive one: a hosted
     * provider sees nothing above internal figures, whatever it is approved for, and
     * identifying detail is pseudonymised before it goes out.
     */
    public const PRIVACY_MODE = 'ai.privacy_mode';

    public const PRIVACY_PROTECTED = 'protected';

    public const PRIVACY_APPROVED = 'approved';

    /** Seconds. Bounded on read rather than trusted. */
    public const CONNECT_TIMEOUT = 'ai.timeout_connect';

    public const READ_TIMEOUT = 'ai.timeout_read';

    /** The settings group these rows are filed under. */
    public const GROUP = 'ai';

    public static function string(string $key, string $default = ''): string
    {
        $value = AppSetting::get($key, $default);

        return is_string($value) ? trim($value) : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = AppSetting::get($key, $default);

        return is_bool($value) ? $value : (bool) $value;
    }

    /** An integer setting, clamped to a range a mistyped value cannot escape. */
    public static function int(string $key, int $default, int $min, int $max): int
    {
        $value = AppSetting::get($key, $default);

        return max($min, min($max, is_numeric($value) ? (int) $value : $default));
    }

    public static function put(string $key, mixed $value, bool $secret = false, ?int $userId = null): void
    {
        AppSetting::set($key, $value, self::GROUP, $secret, $userId);
    }

    /** @param list<string> $keys */
    public static function forget(array $keys): void
    {
        foreach ($keys as $key) {
            AppSetting::query()->where('key', $key)->delete();
            Cache::forget("app_setting:{$key}");
        }
    }
}
