<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\ComparedWithOdoo;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Domain\Access\StandingGrant;
use App\Domain\Access\TwoFactor;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Closure;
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
            'recovering_since' => 'datetime',
            'failed_login_count' => 'integer',
        ];
    }

    /**
     * A new password, and who knows it. Nothing is saved here.
     *
     * Every password of an account is written by this and by nothing else, because whether somebody can
     * be the second of two people rests on who typed the password they sign in with. `$knownTo` is
     * nobody where it was made up and told to no one, and then it counts as never chosen.
     */
    public function givePassword(string $hashed, ?self $knownTo, bool $mustChange = false): static
    {
        return $this->forceFill([
            'password' => $hashed,
            'password_set_by' => $knownTo?->getKey(),
            'password_changed_at' => $knownTo === null ? null : now(),
            'must_change_password' => $mustChange,
        ]);
    }

    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by')->withTrashed();
    }

    public function passwordSetBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'password_set_by')->withTrashed();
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

    /**
     * Legal entities granted to this user **directly**.
     *
     * Not the whole of what they reach. V4 §29's access to an Odoo-linked legal entity is derived
     * from `companies()` above by {@see LegalEntityContext}, so that there is
     * one grant to audit and revoking the company revokes the legal access in the same act. This
     * table is only for the entities no company can reach — a standalone legal entity and a planned
     * one — and reading it as "the user's legal entities" would under-report by every linked entity
     * they hold. Ask the context, not this relation.
     */
    public function legalEntities(): BelongsToMany
    {
        return StandingGrant::only($this->belongsToMany(LegalEntity::class, StandingGrant::TABLE));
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

    /**
     * Whether this account belongs to somebody from outside the business.
     *
     * It opens nothing by itself. What it may do is asked of the engagement that stands at the
     * moment of asking, and is never kept on this object.
     */
    public function isFromOutside(): bool
    {
        // Asked of people out of a list, and of one read with two of their columns. Neither may
        // make somebody from outside look like a colleague, so what is missing is fetched.
        if ($this->exists && ! array_key_exists('role_id', $this->attributes)) {
            return self::query()->withTrashed()->findOrFail($this->getKey())->isFromOutside();
        }

        return ! $this->is_owner && $this->role_id !== null && Roles::isOutside($this->loadMissing('role')->role?->key);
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
        if ($this->isFromOutside()) {
            return app(EngagementInForce::class)->keysOf($this);
        }

        return once(function (): array {
            if ($this->is_owner) {
                return Permission::query()->orderBy('key')->pluck('key')->all();
            }

            $fromRole = $this->role
                ? ReadOnce::of('what the role opens '.$this->role->id, fn (): array => $this->role->permissions()->orderBy('key')->pluck('key')->all())
                : [];

            $keys = array_flip($fromRole);

            foreach ($this->permissionOverrides as $permission) {
                if ($permission->pivot->granted) {
                    $keys[$permission->key] = true;
                } else {
                    unset($keys[$permission->key]);
                }
            }

            // In one order however the database reads what was given by hand: the same question has one answer.
            $keys = array_keys($keys);
            sort($keys);

            return $keys;
        });
    }

    /**
     * The keys that open something, which is not always the keys the record holds.
     *
     * See {@see Permissions::refinements()}. Six of §27's keys were carved out of a coarser key
     * that already existed, and a reader who holds the carve-out and not the key it was carved
     * from holds a refinement of nothing: `finance.view_tax` narrows *which* of finance's
     * figures may be read, so without `finance.view` there is nothing for it to narrow.
     *
     * This is the set every gate must ask. `permissionKeys()` above is the grant as stored —
     * role, then overrides — and is the right answer to "what is on this account", which is why
     * the administration screens and the cache keys still read it. It is the wrong answer to
     * "may this reader do X", and the difference is not academic: `ReportDefinition::permits()`
     * asked the stored set and let a reader holding `finance.view_tax` without `finance.view`
     * run, export and schedule seven reports that `hasPermission()` refuses them. Having one
     * filtered list, computed once, is what stops the next gate making the same mistake — a
     * route can stack two middlewares, and a tool or a report definition that reads one key
     * cannot.
     *
     * The owner holds everything by construction, so the filter is a no-op for them and is
     * skipped rather than relied on.
     *
     * @return list<string>
     */
    public function grantedPermissionKeys(): array
    {
        return app(AuthorityCeiling::class)->cut($this->keysThatOpen());
    }

    /**
     * The same whatever ceiling stands. For what is worked out once and kept on this object, and for
     * no question about what somebody may do.
     *
     * @return list<string>
     */
    public function keysThatOpen(): array
    {
        if ($this->isFromOutside()) {
            return $this->permissionKeys();
        }

        return once(function (): array {
            $keys = $this->permissionKeys();

            if ($this->is_owner) {
                return $keys;
            }

            $held = array_flip($keys);

            return array_values(array_filter($keys, static fn (string $key): bool => Permissions::opensWith($key, $held)));
        });
    }

    /**
     * What this person was given for named companies, beside what the role gives for all of them.
     *
     * Never part of the list above: whoever reads that asks what is held everywhere.
     *
     * @return array<string, list<int>> company ids by permission, and only what opens something now
     */
    public function companyPermissions(): array
    {
        if ($this->is_owner || $this->isFromOutside()) {
            return [];
        }

        return app(AuthorityCeiling::class)->cutKeys(once(fn (): array => CompanyAuthority::standing($this)));
    }

    /**
     * What this person was given for named legal entities, for the books those keep here.
     *
     * @return array<string, list<int>> legal entity ids by permission, and only what opens something now
     */
    public function entityPermissions(): array
    {
        if ($this->is_owner || $this->isFromOutside()) {
            return [];
        }

        return app(AuthorityCeiling::class)->cutKeys(once(fn (): array => CompanyAuthority::standingAtEntities($this)));
    }

    /**
     * Everything on record that decides what this person may see, for the key an answer is kept
     * under: what is stored for every company, what was given for a named one, and the ceiling.
     *
     * @return list<string>
     */
    public function authorityOnRecord(): array
    {
        $keys = [...$this->permissionKeys(), ...array_filter([app(AuthorityCeiling::class)->mark()])];

        foreach ($this->companyPermissions() as $permission => $companyIds) {
            foreach ($companyIds as $companyId) {
                $keys[] = $permission.'@'.$companyId;
            }
        }

        foreach ($this->entityPermissions() as $permission => $entityIds) {
            foreach ($entityIds as $entityId) {
                $keys[] = $permission.'@entity:'.$entityId;
            }
        }

        return $keys;
    }

    /**
     * Does this reader hold a permission — and, where it refines another, that one as well?
     *
     * One given for named companies is held where the request is about those companies and no
     * others. About somebody who is not the reader of this request, and about one record, ask
     * {@see CompanyAuthority} with the company or the legal entity.
     */
    public function hasPermission(string $key): bool
    {
        return app(AuthorityCeiling::class)->allows($key) && ($this->is_owner
            || in_array($key, $this->keysThatOpen(), true)
            || (in_array($key, Permissions::givenByCompany(), true) && app(AuthorityInView::class)->covers($this, $key)));
    }

    /**
     * Whether this is an owner to whom everything is open, for whatever is asked without naming a permission.
     *
     * Under a ceiling nobody is. What an owner alone may do is then not to be had, and the rest goes by
     * the permissions on its list, like for anybody else. Whose row or company something is still goes
     * by `is_owner`.
     */
    public function actsAsOwner(): bool
    {
        return $this->is_owner && ! app(AuthorityCeiling::class)->stands();
    }

    /**
     * Whether this reader may be shown a figure that is declared behind a permission, which for an
     * amount of tax is not that permission alone: {@see Permissions::figuresNeed()}. While a file is
     * being written it is asked for the file, so one that holds other things leaves the tax out of it.
     */
    public function mayReadFiguresOf(string $permission): bool
    {
        return $this->missingForFiguresOf($permission) === null;
    }

    /** Which permission it is they lack for them, so that whoever is refused learns what to ask for. */
    public function missingForFiguresOf(string $permission): ?string
    {
        $authority = app(AuthorityInView::class);
        $lacks = $this->firstMissing(Permissions::figuresNeed($permission, $authority->isForAFile()));

        // The last one asked for. Whoever lacks nothing else has these figures on the page, and the
        // file says of itself that they are not in it.
        if ($lacks === Permissions::TAX_EXPORT) {
            $authority->leaveOut($lacks);
        }

        return $lacks;
    }

    /**
     * What this reader lacks for the amounts of a figure where it is compared with Odoo, by company.
     * {@see ComparedWithOdoo::lacks()}
     *
     * @return Closure(string, int): ?string
     */
    public function missingForComparedAmounts(): Closure
    {
        return ComparedWithOdoo::lacks($this);
    }

    /** What this person lacks to read amounts of tax that are on record, or null. */
    public function missingForRecordedTax(): ?string
    {
        return $this->missingForFiguresOf(Permissions::FINANCE_VIEW_TAX);
    }

    /**
     * Whether figures declared behind these permissions may leave in a file made for this reader. It
     * takes more than seeing them: {@see Permissions::filesNeed()}.
     *
     * @param  list<string>  $permissions
     */
    public function mayTakeAway(array $permissions): bool
    {
        return $this->firstMissing(Permissions::filesNeed($permissions)) === null;
    }

    /**
     * The first of these this reader does not hold, so that whatever is withheld can say what it needs.
     *
     * @param  list<string>  $permissions
     */
    public function firstMissing(array $permissions): ?string
    {
        foreach ($permissions as $permission) {
            if (! $this->hasPermission($permission)) {
                return $permission;
            }
        }

        return null;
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

        if ($this->isFromOutside()) {
            return in_array($companyId, app(EngagementInForce::class)->companyIds($this), true);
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

        // As it is stored by now: attempts that arrive together each read the count from before the others.
        $this->forceFill(['failed_login_count' => (int) self::query()->withTrashed()->whereKey($this->getKey())->value('failed_login_count')])
            ->syncOriginalAttribute('failed_login_count');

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

    // ── Identity ─────────────────────────────────────────────────────────────────

    /**
     * What this account signs in with.
     *
     * Since the owner began creating accounts by hand, `email` is nullable and a `username`
     * may stand in its place, so nothing may read `$user->email` and assume a value. The
     * username is preferred when both exist: it is what the owner typed and what he will tell
     * the person to use.
     *
     * Returns null only for a row that has neither, which the table's own
     * `users_identifier_present` check will not hold — the null branch is here so that a model
     * built in memory and not yet saved does not fatal on a label.
     */
    public function signInIdentifier(): ?string
    {
        return $this->username ?: ($this->email ?: null);
    }

    /**
     * How this account is named in the audit trail, the security log and a TOTP entry.
     *
     * Never null, and never a bare database id. `AuditLogger` wrote `$actor?->email` into
     * `actor_label` and {@see TwoFactor} put it in the `otpauth:` URI; with
     * an account that has no address, the first would have recorded every administrative act
     * against a blank label and the second would have offered the authenticator an entry
     * labelled with nothing. The name is the last resort rather than the first, because two
     * colleagues may share a name and no two accounts may share an identifier.
     */
    public function signInLabel(): string
    {
        return $this->signInIdentifier() ?? (string) $this->name;
    }

    /**
     * Normalise a typed sign-in identifier to the form the columns hold.
     *
     * Both columns store lower case — `email` always has, and `username` is written that way
     * for the same reason — so the comparison folds case here and nowhere else. A keyboard
     * that capitalises the first letter of a name, and a password manager filling a field it
     * has capitalised, must not produce "those credentials are wrong"; that exact failure is
     * what `LoginEmailNormalisationTest` was written about.
     */
    public static function normaliseIdentifier(string $identifier): string
    {
        return mb_strtolower(trim($identifier));
    }

    /**
     * Find the account a typed identifier names — an e-mail address or a username.
     *
     * One query over both columns, which is safe to do because the two namespaces cannot
     * overlap: every e-mail address contains '@' and a username may not, enforced in validation
     * and by the `users_username_is_not_an_address` check on the table. Without that guarantee
     * this lookup could match two different accounts and sign the caller into whichever the
     * planner returned first.
     */
    public static function findBySignInIdentifier(string $identifier): ?self
    {
        $normalised = self::normaliseIdentifier($identifier);

        if ($normalised === '') {
            return null;
        }

        return self::query()
            ->where(fn ($query) => $query
                ->where('email', $normalised)
                ->orWhere('username', $normalised))
            ->first();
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
