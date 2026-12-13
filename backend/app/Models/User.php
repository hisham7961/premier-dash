<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_owner' => 'boolean',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'locked_until' => 'datetime',
            'failed_login_count' => 'integer',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function companyAccess(): HasMany
    {
        return $this->hasMany(UserCompanyAccess::class);
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'user_company_access');
    }

    public function permissionOverrides(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user')->withPivot('granted');
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(UserPreference::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    // ── Authorisation ────────────────────────────────────────────────────────────

    /**
     * Effective permission = role grant, then per-user override (which may add or revoke).
     * The owner holds every permission by construction.
     *
     * @return list<string>
     */
    public function permissionKeys(): array
    {
        return once(function (): array {
            if ($this->is_owner) {
                return Permission::query()->pluck('key')->all();
            }

            $fromRole = $this->role
                ? $this->role->permissions()->pluck('key')->all()
                : [];

            $keys = array_flip($fromRole);

            foreach ($this->permissionOverrides as $permission) {
                if ($permission->pivot->granted) {
                    $keys[$permission->key] = true;
                } else {
                    unset($keys[$permission->key]);
                }
            }

            return array_keys($keys);
        });
    }

    public function hasPermission(string $key): bool
    {
        return $this->is_owner || in_array($key, $this->permissionKeys(), true);
    }

    public function hasAnyPermission(string ...$keys): bool
    {
        foreach ($keys as $key) {
            if ($this->hasPermission($key)) {
                return true;
            }
        }

        return false;
    }

    public function canAccessCompany(int $companyId): bool
    {
        if ($this->is_owner) {
            return Company::query()->whereKey($companyId)->where('is_active', true)->exists();
        }

        return $this->companyAccess()->where('company_id', $companyId)->exists();
    }

    // ── Login hardening ──────────────────────────────────────────────────────────

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function registerFailedLogin(): void
    {
        $this->increment('failed_login_count');

        $max = (int) config('premier.login.max_attempts', 5);

        if ($this->failed_login_count >= $max) {
            $this->forceFill([
                'locked_until' => CarbonImmutable::now()
                    ->addMinutes((int) config('premier.login.lockout_minutes', 15)),
            ])->save();
        }
    }

    public function registerSuccessfulLogin(?string $ip): void
    {
        $this->forceFill([
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => CarbonImmutable::now(),
            'last_login_ip' => $ip,
        ])->save();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    public function effectiveReportingCurrency(): string
    {
        return $this->reporting_currency
            ?: (string) config('premier.default_reporting_currency', 'KWD');
    }

    public function effectiveTimezone(): string
    {
        return $this->timezone ?: (string) config('premier.business_timezone', 'Asia/Kuwait');
    }
}
