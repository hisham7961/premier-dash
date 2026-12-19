<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\TwoFactorPolicy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Everything `toArray()` reads, ready for `$user->load(...)`.
     *
     * One definition, because the two paths that build this resource — `LoginController` and
     * `SessionController` — must load the same thing or `/auth/me` and the login response
     * disagree about the same person. Both loaded `role` and `companies` and neither loaded
     * `companies.connection`, so `CompanySummaryResource::connectionName()` fell through to
     * its explicit query and issued one more per company on every login and every `/auth/me`.
     *
     * The order is the owner's own `sequence`, as `CompanyContext::companies()` serves it:
     * both clients read this list as the switcher's companies and group it under the Odoo
     * account each belongs to, and a grouping presented in insertion order of a pivot table is
     * presented in no order at all. Columns are named for the join's sake — the pivot carries
     * an `id` too.
     *
     * @return array<int|string, mixed>
     */
    public static function relations(): array
    {
        return [
            'role',
            'companies' => static fn ($query) => $query
                ->with('connection:id,name')
                ->orderBy('companies.sequence')
                ->orderBy('companies.id'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            // Nullable since the owner began creating accounts by hand: a username may stand in
            // its place, so a client must not render this as "the account's address" without
            // checking. `sign_in_identifier` is the one to show somebody who is asking what
            // they type at the sign-in screen.
            'email' => $this->email,
            'username' => $this->username,
            'sign_in_identifier' => $this->signInIdentifier(),
            'is_owner' => (bool) $this->is_owner,
            'role' => $this->whenLoaded('role', fn () => [
                'key' => $this->role?->key,
                'name' => $this->role?->name,
                'name_ar' => $this->role?->name_ar,
            ]),
            'permissions' => $this->grantedPermissionKeys(),
            'preferences' => [
                'locale' => $this->locale,
                'timezone' => $this->effectiveTimezone(),
                'theme' => $this->theme,
                'reporting_currency' => $this->effectiveReportingCurrency(),
            ],
            'security' => [
                'two_factor_enabled' => $this->hasTwoFactorEnabled(),
                // Whether anybody is obliged to enrol, as distinct from whether this account
                // has. Shipped false, so a client can present two-factor as the option it now
                // is instead of as a step the person has not finished.
                'two_factor_required_for_admin' => TwoFactorPolicy::requiredForAdministration(),
                'must_change_password' => (bool) $this->must_change_password,
                // The rules the change-password screen must state. `/auth/me` is one of the
                // three endpoints an account with `must_change_password` can still reach, which
                // is what makes this the right place to carry them: `ForcePasswordPage` can say
                // "at least four characters" rather than letting the person discover the
                // minimum by being refused.
                'password_policy' => PasswordPolicy::current(),
                'last_login_at' => $this->last_login_at?->toIso8601String(),
            ],
            'companies' => CompanySummaryResource::collection($this->whenLoaded('companies')),
        ];
    }
}
