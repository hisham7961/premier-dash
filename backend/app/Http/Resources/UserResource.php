<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Access\AuthorityMark;
use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Access\TwoFactorPolicy;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Work\Inbox;
use App\Domain\Navigation\Page;
use App\Domain\Navigation\PageAccess;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Http\Support\Consolidation\KeptTwice;
use App\Http\Support\EngagementView;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * What `toArray()` reads off the model, ready for `$user->load(...)`.
     *
     * One definition, because the two paths that build this resource — `LoginController` and
     * `SessionController` — must load the same thing or `/auth/me` and the login response
     * disagree about the same person.
     *
     * @return list<string>
     */
    public static function relations(): array
    {
        return ['role'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $scope = app(ScopeSelection::class);
        $off = app(CapabilityStates::class)->offForReader($this->resource);
        $offAsWell = [
            ...(app(StrategySwitch::class)->isOffFor($this->resource) ? [Page::STRATEGY] : []),
            ...(app(WorkforceSwitch::class)->isOffFor($this->resource) ? [Page::WORKFORCE] : []),
            ...(app(EnterpriseSwitch::class)->isOffFor($this->resource) ? [Page::ENTERPRISE] : []),
        ];
        $resting = app(CapabilityStates::class)->offForReader($this->resource, resting: true);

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
            /*
             * The pages this reader has, by the names both clients have for them. One that is not theirs
             * is not in it. `authority` is what stands on every other answer as `X-Authority`: where the
             * two differ, this was read before something changed.
             */
            'pages' => (object) app(PageAccess::class)->for($this->resource, [...$off, ...$offAsWell], $resting),
            'authority' => app(AuthorityMark::class)->of($this->resource),
            // For what somebody may do on a page, and for the applications of the release before.
            'permissions' => $this->grantedPermissionKeys(),
            // What was given for named companies only, and which: a page about another company is
            // answered as though none of this were held.
            'company_permissions' => (object) $this->companyPermissions(),
            // The same for the books a company keeps here, by the company itself: it has none in Odoo.
            'entity_permissions' => (object) $this->entityPermissions(),
            // Somebody from outside the business, and what for. Their pages are drawn from the
            // engagement they choose, and one that has ended is still named to them.
            'from_outside' => $this->isFromOutside(),
            'engagements' => $this->isFromOutside() ? EngagementView::ofAdviser($this->resource) : [],
            'preferences' => [
                'locale' => $this->locale,
                'timezone' => $this->effectiveTimezone(),
                'theme' => $this->theme,
                'reporting_currency' => $this->effectiveReportingCurrency(),
            ],
            'security' => [
                'two_factor_enabled' => $this->hasTwoFactorEnabled(),
                // Somebody who runs out of them unnoticed has nothing left but the telephone.
                'recovery_codes_left' => $this->hasTwoFactorEnabled() ? count((array) $this->two_factor_recovery_codes) : null,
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
                'password_policy' => PasswordPolicy::for($this->resource),
                'last_login_at' => $this->last_login_at?->toIso8601String(),
            ],
            // What the switcher offers, under the Odoo account each belongs to.
            'companies' => CompanySummaryResource::collection($companies = $scope->choicesFor($this->resource)),
            // Two of them that look like one business: chosen together, its figures are counted twice.
            'companies_kept_twice' => app(KeptTwice::class)->among($companies),
            /*
             * Whose figures a request that names no company is answered with: the company this
             * reader last chose, or their first. Said here because neither client could know.
             * Both read "nothing chosen" as "every company" and wrote that over one company's
             * figures.
             */
            'selected_company_ids' => $scope->resolve($this->resource, null) ?? [],
            /*
             * The parts of the compliance centre that are on for none of the companies this reader
             * can open. Both clients leave them out of the menu. One that is off for a single
             * company is said beside that company, in `GET /legal/entities`. A register that is off
             * and still read stays in the menu, and is named by itself so that it can be marked.
             */
            'legal_parts_off' => $off,
            'legal_parts_resting' => $resting,
            /*
             * How much waits for this reader in the compliance centre, for the one entry of the menu.
             * With the session, because the menu is drawn from it and nothing more need be asked. Null
             * where the centre is not theirs, or where it could not be counted: a number beside a menu
             * must not stand between anybody and signing in.
             */
            'legal_waiting' => $this->hasPermission(Permissions::LEGAL_VIEW)
                ? rescue(fn (): int => app(Inbox::class)->waiting($this->resource))
                : null,
        ];
    }
}
