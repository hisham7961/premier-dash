<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Platform\IntegrationProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * One outside service, with the key the owner typed in the dashboard.
 *
 * The secret is encrypted at rest and NEVER exposed: hidden from array and JSON serialisation,
 * excluded from audit payloads, and decrypted only inside the client that calls the provider. The
 * same contract `OdooConnection` keeps, for the same reason — this repository is PUBLIC, and a
 * model that serialises a secret is one `dd()` away from a key in a screenshot.
 *
 * ## Stored, enabled and verified are three different states
 *
 * `isConfigured()` says the row has what it needs. `is_enabled` says the owner has consented to
 * this platform actually talking to the provider — which, for monitoring, means consenting to error
 * reports leaving the building, and is not the same act as pasting a key. `verified_at` says an
 * authenticated round trip succeeded. A screen that collapsed these would show a green tick for a
 * key with a trailing space, and the owner has already been shown one connection that reported
 * itself healthy while every dataset under it failed.
 */
class PlatformIntegration extends Model
{
    protected $guarded = ['id'];

    /**
     * The encrypted half never leaves the server, in any serialisation, ever.
     *
     * `$hidden` rather than a careful controller: a controller is a place somebody adds a debug
     * line, and `$hidden` holds whatever the route does.
     */
    protected $hidden = ['secret_encrypted'];

    protected function casts(): array
    {
        return [
            'public_config' => 'array',
            'privacy_policy' => 'array',
            'is_enabled' => 'boolean',
            'secret_set_at' => 'immutable_datetime',
            'enabled_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
        ];
    }

    public function secretSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'secret_set_by')->withTrashed();
    }

    public function enabledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enabled_by')->withTrashed();
    }

    /**
     * Store a secret, keeping its shadow fields in step.
     *
     * The last four characters are kept so a screen can show WHICH key is stored without decrypting
     * it — the owner needs to tell the key they pasted from the one they rotated, and reading the
     * whole thing back to them to answer that question would defeat the encryption.
     */
    public function putSecret(string $plain, ?User $by = null): void
    {
        $this->secret_encrypted = Crypt::encryptString($plain);
        $this->secret_last_four = Str::substr($plain, -4);
        $this->secret_set_at = CarbonImmutable::now();
        $this->secret_set_by = $by?->id;

        /*
         * A new key is an unverified key. Keeping the old `verified_at` would leave a row saying a
         * round trip succeeded — about a secret that is no longer the one stored.
         */
        $this->verified_at = null;
        $this->last_error_code = null;
        $this->last_error_detail = null;
    }

    /**
     * The secret, decrypted.
     *
     * Deliberately a method and not an accessor: an accessor named `secret` is one that appears in
     * a `toArray()` the moment somebody adds it to `$appends`, and a method has to be called on
     * purpose by code that knows what it is asking for.
     */
    public function secret(): ?string
    {
        if (blank($this->secret_encrypted)) {
            return null;
        }

        return Crypt::decryptString((string) $this->secret_encrypted);
    }

    public function hasSecret(): bool
    {
        return filled($this->secret_encrypted);
    }

    /** One public value, by name. */
    public function publicValue(string $key, ?string $default = null): ?string
    {
        $config = is_array($this->public_config) ? $this->public_config : [];
        $value = $config[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    /**
     * Whether the row holds what the provider declared it needs.
     *
     * Configured is not enabled and is not verified. This answers only: if the owner turned it on
     * right now, would there be something to send?
     */
    public function isConfigured(): bool
    {
        $provider = (string) $this->provider;

        foreach (IntegrationProvider::requiredPublicFieldsOf($provider) as $field) {
            if ($this->publicValue($field) === null) {
                return false;
            }
        }

        if (IntegrationProvider::secretIsRequiredFor($provider) && ! $this->hasSecret()) {
            return false;
        }

        return true;
    }

    /**
     * Whether this platform may actually talk to the provider.
     *
     * Three conditions, every one of them necessary. The configured check is here rather than left
     * to the caller because an enabled row that is missing a required field is exactly the shape a
     * half-finished form leaves behind, and the caller that forgets to check is the one that sends
     * a report to a DSN that is an empty string.
     */
    public function isLive(): bool
    {
        return $this->is_enabled === true && $this->isConfigured();
    }

    /**
     * What this platform is allowed to send, for one named permission.
     *
     * Defaults come from the provider's declaration and the stored policy only NARROWS or widens
     * what the owner changed — an unknown key answers the declared default rather than true, so a
     * policy written before a new field existed does not silently permit it.
     */
    public function mayShare(string $what): bool
    {
        $policy = is_array($this->privacy_policy) ? $this->privacy_policy : [];

        if (array_key_exists($what, $policy)) {
            return (bool) $policy[$what];
        }

        return IntegrationProvider::privacyDefaultsOf((string) $this->provider)[$what] ?? false;
    }

    /**
     * The row for a provider, or a fresh unsaved one.
     *
     * Never creates on read: a row written by a page load is a row whose `created_at` says the
     * owner configured something on a day they only looked at the screen.
     */
    public static function forProvider(string $provider): self
    {
        /** @var self|null $row */
        $row = static::query()->where('provider', $provider)->first();

        if ($row instanceof self) {
            return $row;
        }

        $fresh = new self;
        $fresh->provider = $provider;
        $fresh->public_config = [];
        $fresh->privacy_policy = [];
        $fresh->is_enabled = false;

        return $fresh;
    }

    /** Whether a provider is configured, enabled and has what it needs — without loading twice. */
    public static function live(string $provider): ?self
    {
        $row = static::forProvider($provider);

        return $row->exists && $row->isLive() ? $row : null;
    }

    /**
     * The monitoring row, if it is live, cached for the length of one request.
     *
     * Named rather than left to callers, because the capturer reads it on the unhappy path: an
     * exception handler that issued a query per fault would turn a burst of faults into a burst of
     * queries, on the one code path that must not add load. The cache is per request, so the owner
     * turning monitoring off takes effect on the next one.
     *
     * The privacy policy is read even when nothing is being forwarded, because the scrubbing rules
     * also decide how faults are GROUPED — the owner letting money through means a figure is part
     * of a fault's identity, and a group computed one way and read the other would split.
     */
    public static function liveSentry(): ?self
    {
        $key = 'platform.monitoring.live';

        if (app()->bound($key)) {
            /** @var self|null $cached */
            $cached = app($key);

            return $cached;
        }

        try {
            $row = static::live(IntegrationProvider::SENTRY);
        } catch (\Throwable) {
            // Reading configuration must never be what breaks error capture.
            $row = null;
        }

        app()->instance($key, $row);

        return $row;
    }

    /**
     * Forget the per-request cache.
     *
     * Called by the vault after a change and by tests. The cache lives on the container rather than
     * in a method-local static precisely so that it CAN be cleared: a static would survive a write
     * in the same request and leave the owner's change apparently ignored until the next one.
     */
    public static function forgetCachedSentry(): void
    {
        app()->forgetInstance('platform.monitoring.live');
    }
}
