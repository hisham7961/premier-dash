<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Key/value application settings. Secret values are encrypted at rest and never
 * serialised — reading one returns a masked placeholder unless asked for explicitly
 * by server-side code.
 */
class AppSetting extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'array',
            'is_secret' => 'boolean',
        ];
    }

    /**
     * Read a setting, cached.
     *
     * What goes into the cache is a plain array, never the model: a serialised Eloquent
     * instance cannot be revived from a cache store that deserialises before the
     * application's classes are loaded, which fails as an "incomplete object" at the first
     * property access rather than as a cache miss.
     *
     * A secret's value is never cached either. It is decrypted from the row on each read,
     * which costs a query and keeps plaintext out of a store that other processes — and, with
     * Redis, other tooling — can read.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        /** @var array{state: string, value?: mixed} $cached */
        $cached = Cache::remember(
            "app_setting:{$key}",
            now()->addMinutes(10),
            function () use ($key): array {
                $row = static::query()->where('key', $key)->first();

                if ($row === null) {
                    return ['state' => 'missing'];
                }

                if ($row->is_secret) {
                    return ['state' => 'secret'];
                }

                return ['state' => 'value', 'value' => $row->value['v'] ?? null];
            }
        );

        return match ($cached['state'] ?? 'missing') {
            'secret' => static::query()->where('key', $key)->first()?->decryptedValue() ?? $default,
            'value' => $cached['value'] ?? $default,
            default => $default,
        };
    }

    public static function set(string $key, mixed $value, string $group = 'general', bool $secret = false, ?int $userId = null): void
    {
        $stored = $secret
            ? ['v' => Crypt::encryptString(is_string($value) ? $value : json_encode($value))]
            : ['v' => $value];

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $stored, 'group' => $group, 'is_secret' => $secret, 'updated_by' => $userId],
        );

        Cache::forget("app_setting:{$key}");
    }

    public function decryptedValue(): mixed
    {
        if (! $this->is_secret) {
            return $this->value['v'] ?? null;
        }

        try {
            $plain = Crypt::decryptString((string) ($this->value['v'] ?? ''));
        } catch (\Throwable) {
            return null;
        }

        $decoded = json_decode($plain, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $plain;
    }

    /** What the admin API is allowed to show for a secret. */
    public function maskedValue(): mixed
    {
        return $this->is_secret ? '••••••••' : ($this->value['v'] ?? null);
    }
}
