<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * An Odoo endpoint plus its credentials and health.
 *
 * The API key is stored encrypted and is NEVER exposed: it is hidden from array/JSON
 * serialisation, excluded from audit payloads, and only ever decrypted inside OdooClient.
 *
 * DELETING ONE IS GUARDED. Every foreign key pointing at this table is ON DELETE CASCADE,
 * and `companies` is one of them, so a single `delete()` would take the whole mirror — and
 * the owner's own targets, thresholds, notification rules and per-company staff access —
 * with it. A `deleting` listener registered in OdooServiceProvider::boot() refuses while the
 * connection still holds anything. It is a model event rather than a controller check so
 * that no path — HTTP, console, queue or tinker — can fire that cascade as a side effect of
 * something else, and it is registered outside this class because a model may not import the
 * Odoo layer (ARCHITECTURE.md rule 1, enforced by LayeringTest).
 */
class OdooConnection extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** Never serialise the ciphertext — not to the admin UI, not to logs, not to the API. */
    protected $hidden = ['api_key_encrypted'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'verified_at' => 'datetime',
            'initial_sync_completed_at' => 'datetime',
            // Read before an upgrade that asks more of an account, and read on while it is asked.
            'carried_over_at' => 'immutable_datetime',
            'version_info' => 'array',
            'capability_ladder' => 'array',
            'capabilities_checked_at' => 'immutable_datetime',
            'server_capabilities' => 'array',
            'server_detected_at' => 'datetime',
            'server_major' => 'integer',
            // P2: which wire this account speaks, and when the protocols it answers were probed.
            'protocol_detected_at' => 'datetime',
            'protocol_answers' => 'array',
            'api_key_created_at' => 'datetime',
            'api_key_expires_at' => 'datetime',
            'api_key_reminder_sent_at' => 'datetime',
            'circuit_opened_at' => 'datetime',
            'last_health_check_at' => 'datetime',
            'timeout_seconds' => 'integer',
            'max_concurrency' => 'integer',
            'max_retries' => 'integer',
            'page_size' => 'integer',
            'min_sync_interval_seconds' => 'integer',
            'subscription_probed_at' => 'datetime',
            'consecutive_failures' => 'integer',
        ];
    }

    public function capabilities(): HasMany
    {
        return $this->hasMany(OdooCapability::class);
    }

    public function checkpoints(): HasMany
    {
        return $this->hasMany(SyncCheckpoint::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Every account the owner has connected and not disabled, in a stable order.
     *
     * @return Collection<int, self>
     */
    public static function activeConnections(): Collection
    {
        return static::query()->where('is_active', true)->orderBy('id')->get();
    }

    /**
     * The account to use when the caller has not named one.
     *
     * Ordered by id, so the answer is the same on every call rather than whatever the
     * database happened to return first. It is the OLDEST connection — the one installed
     * before the platform supported more than one.
     *
     * Anything that already knows which account it means must not use this. With several
     * accounts connected there is no such thing as "the" connection, and a caller that asks
     * for one anyway gets the first, which is an answer about a different business than the
     * one it was probably asking about.
     */
    public static function active(): ?self
    {
        return static::query()->where('is_active', true)->orderBy('id')->first();
    }

    /**
     * Store a new key. Also records the last four characters so the owner can recognise
     * which key is installed without the key ever being readable again.
     */
    public function setApiKey(#[\SensitiveParameter] string $plain, ?CarbonImmutable $expiresAt = null): void
    {
        $plain = trim($plain);

        $this->api_key_encrypted = Crypt::encryptString($plain);
        $this->api_key_last_four = Str::substr($plain, -4);
        $this->api_key_created_at = CarbonImmutable::now();
        // Odoo 19 keys expire after at most three months under the documented policy.
        $this->api_key_expires_at = $expiresAt
            ?? CarbonImmutable::now()->addDays((int) config('odoo.key_max_lifetime_days', 90));
        $this->api_key_reminder_sent_at = null;
        // A replaced key invalidates the previous verification.
        $this->verified_at = null;
    }

    public function plainApiKey(): ?string
    {
        if (blank($this->api_key_encrypted)) {
            // Local scripted setup only; production keys always come from the database.
            return config('odoo.api_key') ?: null;
        }

        try {
            return Crypt::decryptString($this->api_key_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    public function hasApiKey(): bool
    {
        return filled($this->api_key_encrypted) || filled(config('odoo.api_key'));
    }

    /**
     * This account as a question to its own server reads it, as soon as it has a key.
     *
     * A new account shows the demo dataset until its owner goes live, and a test made there would give
     * the demo's answers under the name of a server nobody asked. A copy, and never saved.
     */
    public function towardsItsServer(): self
    {
        $copy = clone $this;

        if ($this->hasApiKey()) {
            $copy->provider = 'json2';
        }

        return $copy;
    }

    public function isMock(): bool
    {
        return $this->provider === 'mock';
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function keyDaysRemaining(): ?int
    {
        if ($this->api_key_expires_at === null) {
            return null;
        }

        return (int) CarbonImmutable::now()->startOfDay()
            ->diffInDays($this->api_key_expires_at->startOfDay(), false);
    }

    public function keyIsExpired(): bool
    {
        $remaining = $this->keyDaysRemaining();

        return $remaining !== null && $remaining < 0;
    }
}
