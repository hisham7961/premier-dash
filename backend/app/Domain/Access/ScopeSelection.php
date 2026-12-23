<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Company;
use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which companies a request is about, when the request did not say.
 *
 * `CompanyContext` answers "which of these may this user see". It is deliberately only that:
 * a security boundary, and the narrowest thing a boundary can be is an intersection. What it
 * does not answer is what should happen when nobody chose — and until V3 the answer was
 * "every company the user may see, combined into one figure".
 *
 * That is the defect the owner reported: two businesses' sales added together on the
 * dashboard, with nothing on the screen saying so. V3 §7 says the default is a single
 * selected company and §8 says combining is a feature with a permission of its own. This
 * class is where those two rules live.
 *
 * ## The rules
 *
 * 1. A request that names companies gets exactly those, intersected with its grants.
 * 2. A request that names more than one, or asks for `all`, needs `reports.view_combined`.
 *    Without it the request is refused — not quietly narrowed, because a figure that silently
 *    covers fewer companies than the caller asked for is worse than an error.
 * 3. A request that names none gets the company the user last chose, if they may still see
 *    it, and otherwise the first company they may see. One company, never several.
 * 4. A user with no companies gets none, and `CompanyScope` fails closed as it always did.
 *
 * Rule 3 is why the selection is remembered: the alternative is a dashboard that resets to
 * the first company on every navigation, which is how people end up reading the wrong
 * company's figures without noticing.
 */
final class ScopeSelection
{
    public const PREFERENCE_KEY = 'scope.companies';

    /** What a client sends to ask for everything it is allowed to see. */
    public const ALL = 'all';

    /**
     * The companies a request resolves to, before `CompanyContext` intersects them.
     *
     * Returns null to mean "every company this user may see", which only happens for a
     * request that asked for it and was allowed to.
     *
     * @param  list<int>|null  $requested  parsed from the request; null means the request was silent
     * @return list<int>|null
     *
     * @throws CombinedScopeNotPermitted
     */
    public function resolve(?User $user, ?array $requested, bool $wantsAll = false): ?array
    {
        if ($user === null) {
            return [];
        }

        if ($wantsAll) {
            $this->requireCombined($user);

            return null;
        }

        if ($requested !== null && $requested !== []) {
            if (count($requested) > 1) {
                $this->requireCombined($user);
            }

            return $requested;
        }

        return $this->remembered($user);
    }

    /**
     * Remember a selection the caller made, so the next silent request lands on it.
     *
     * Stored as given rather than as resolved: a user whose access is widened later should
     * find the company they chose, not the intersection that applied the day they chose it.
     * Validity is rechecked on the way out, in `remembered()`.
     *
     * That is this method's contract and not, today, the system's behaviour: the one caller —
     * `CompanySelectionController`, the only writer of this preference since the owner's
     * decision of 2026-12-19 — hands over the scope `CompanyContext` resolved rather than the
     * list the reader sent, as `ResolveCompanyContext` did before it. The intersection can
     * only narrow, so nothing wider than the grant was ever stored either way; what does not
     * arise is the widening case above. Said here rather than quietly: a caller that wants it
     * passes the requested ids, and this method will store them.
     *
     * @param  list<int>  $companyIds
     */
    public function remember(User $user, array $companyIds): void
    {
        $companyIds = array_values(array_unique(array_filter(array_map('intval', $companyIds), fn (int $id) => $id > 0)));

        if ($companyIds === []) {
            return;
        }

        UserPreference::query()->updateOrCreate(
            ['user_id' => $user->id, 'key' => self::PREFERENCE_KEY],
            ['value' => ['company_ids' => $companyIds]],
        );
    }

    /** Forget it, so the next silent request falls back to the first authorised company. */
    public function forget(User $user): void
    {
        UserPreference::query()
            ->where('user_id', $user->id)
            ->where('key', self::PREFERENCE_KEY)
            ->delete();
    }

    /**
     * The stored selection, if the user may still see all of it, otherwise one company.
     *
     * A stored selection that has become partly unauthorised is not narrowed to the part that
     * is still allowed: access was revoked, and the honest response is to put the user back on
     * a single company rather than to keep showing a combined figure that quietly changed what
     * it covers.
     *
     * @return list<int>
     */
    private function remembered(User $user): array
    {
        $allowed = $this->allowedIdsFor($user);

        if ($allowed === []) {
            return [];
        }

        /** @var UserPreference|null $stored */
        $stored = UserPreference::query()
            ->where('user_id', $user->id)
            ->where('key', self::PREFERENCE_KEY)
            ->first();

        $ids = is_array($stored?->value['company_ids'] ?? null)
            ? array_values(array_map('intval', $stored->value['company_ids']))
            : [];

        if ($ids !== [] && array_diff($ids, $allowed) === []) {
            // Still fully authorised. A remembered combination also still needs the
            // permission, which may have been revoked since it was stored.
            if (count($ids) === 1 || $this->mayCombine($user)) {
                return $ids;
            }
        }

        return [$allowed[0]];
    }

    /**
     * The companies this reader may choose between, in the owner's own order.
     *
     * What a switcher offers, and so not the `user_company_access` rows: the owner holds every
     * company without a row for each, and a row outlives the owner deselecting its company or
     * Odoo archiving it. A client that offered the rows offered the owner nothing in the first
     * case and a company that answers no request in the second.
     *
     * @return Collection<int, Company>
     */
    public function choicesFor(User $user): Collection
    {
        return $this->allowed($user)->with('connection:id,name')->get();
    }

    /**
     * The Odoo accounts those companies are read from.
     *
     * @return list<int>
     */
    public function accountsBehind(User $user): array
    {
        return $this->allowed($user)->reorder()->distinct()->pluck('odoo_connection_id')->map(intval(...))->values()->all();
    }

    /**
     * @return list<int>
     */
    private function allowedIdsFor(User $user): array
    {
        return $this->allowed($user)->pluck('id')->map(intval(...))->values()->all();
    }

    /**
     * `is_selected` is the owner's answer to "does this company belong in Premier at all"
     * (V3 §9, §11 step 8), and `is_active` is Odoo's own archive flag. Both narrow the scope,
     * and both are applied here rather than by each caller: everything downstream reads the
     * resolved scope, so this is the one place that makes a deselected company disappear from
     * reports, exports, the assistant and the cache keys at once.
     *
     * Ordered the way the owner ordered the companies, so "the first one" is the same company
     * on every device and in every session rather than whichever row came back first.
     *
     * @return Builder<Company>
     */
    private function allowed(User $user): Builder
    {
        return Company::query()
            ->when(
                ! $user->is_owner,
                fn (Builder $companies) => $companies->whereIn('id', CompanyContext::givenTo($user)),
            )
            ->where('is_active', true)
            ->where('is_selected', true)
            ->orderBy('sequence')
            ->orderBy('id');
    }

    private function mayCombine(User $user): bool
    {
        return $user->hasPermission(Permissions::REPORTS_VIEW_COMBINED);
    }

    /** @throws CombinedScopeNotPermitted */
    private function requireCombined(User $user): void
    {
        if (! $this->mayCombine($user)) {
            throw new CombinedScopeNotPermitted;
        }
    }
}
